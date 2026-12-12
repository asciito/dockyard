<?php

namespace App\Dockyard\Certificates;

use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Operations\Operations;
use App\Dockyard\Router\CaddyConfig;
use App\Dockyard\Support\BinaryFinder;
use App\Dockyard\Support\FileLock;
use App\Dockyard\Support\HomeDirectory;
use App\Dockyard\Support\Paths;
use App\Dockyard\Support\ProgressWriter;
use App\Models\Project;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

/**
 * Per-project certificates issued by the mkcert of this Mac and signed by
 * a local CA that lives in ~/.dockyard/router/certs/ca.
 *
 * mkcert also makes Firefox trust the CA. macOS does not go through it:
 * `mkcert -install` needs sudo with a terminal, and as root macOS refuses
 * to set the trust without the user, so Host::trustCa() does it instead.
 */
class Certificates
{
    private const TIMEOUT = 120;

    /** Longer than the mkcert of the process that holds the CA lock may take. */
    private const CA_WAIT_MILLISECONDS = (self::TIMEOUT + 30) * 1000;

    /**
     * @param  string|null  $binary  explicit mkcert binary (config dockyard.mkcert_binary)
     * @param  list<string>  $searchPaths  where mkcert and certutil are looked up (config dockyard.search_paths)
     */
    public function __construct(
        private readonly Paths $paths,
        private readonly CaddyConfig $caddy,
        private readonly ?string $binary,
        private readonly array $searchPaths,
    ) {}

    /**
     * Whether the project has both its certificate and its key on disk,
     * whatever domains they cover.
     */
    public function exists(string $slug): bool
    {
        return is_file($this->paths->certificate($slug)) && is_file($this->paths->certificateKey($slug));
    }

    /**
     * What the project's certificate covers and until when, or null when it
     * is missing or cannot be read.
     *
     * @return array{domains: list<string>, expires_at: ?CarbonImmutable, issuer: ?string, expired: bool}|null
     */
    public function info(string $slug): ?array
    {
        if (! $this->exists($slug)) {
            return null;
        }

        $parsed = @openssl_x509_parse((string) file_get_contents($this->paths->certificate($slug)));

        if (! is_array($parsed)) {
            return null;
        }

        $domains = [];

        $alternativeNames = explode(',', (string) ($parsed['extensions']['subjectAltName'] ?? ''));

        foreach ($alternativeNames as $entry) {
            $entry = trim($entry);

            if (str_starts_with($entry, 'DNS:')) {
                $domains[] = substr($entry, 4);
            }
        }

        $expires = isset($parsed['validTo_time_t']) ? CarbonImmutable::createFromTimestamp($parsed['validTo_time_t']) : null;

        return [
            'domains' => $domains,
            'expires_at' => $expires,
            'issuer' => $parsed['issuer']['O'] ?? $parsed['issuer']['CN'] ?? null,
            'expired' => $expires?->isPast() ?? false,
        ];
    }

    /**
     * Does the existing certificate cover the project's current domain?
     */
    public function covers(Project $project): bool
    {
        $info = $this->info($project->slug);

        return $info !== null && ! $info['expired'] && in_array($project->domain(), $info['domains'], true);
    }

    /**
     * Issue a certificate for the project's domain and its subdomains,
     * replacing the one it had. mkcert creates the CA the first time.
     *
     * @throws DockyardException
     */
    public function issue(Project $project, ?callable $output = null): void
    {
        $domain = $project->domain();

        $this->paths->ensure();

        $result = $this->creatingCa(fn (): ProcessResult => $this->mkcert([
            '-cert-file', $this->paths->certificate($project->slug),
            '-key-file', $this->paths->certificateKey($project->slug),
            $domain,
            "*.{$domain}",
        ], $output));

        if ($result->failed()) {
            throw DockyardException::commandFailed('mkcert failed', $result);
        }
    }

    /**
     * Delete the project's certificate and key. Nothing is revoked: the CA
     * keeps no list, so a deleted certificate simply stops being served.
     */
    public function delete(string $slug): void
    {
        @unlink($this->paths->certificate($slug));
        @unlink($this->paths->certificateKey($slug));
    }

    /**
     * Delete the local CA, certificate and key, and the certificates of
     * every project, which it signed. Nothing else trusts or uses them once
     * the CA is gone.
     */
    public function deleteCa(): void
    {
        @unlink($this->paths->caCertificate());
        @unlink($this->paths->caKey());

        foreach (glob($this->paths->certificateFiles()) ?: [] as $certificate) {
            @unlink($certificate);
        }
    }

    public function caPath(): string
    {
        return $this->paths->caCertificate();
    }

    /**
     * Whether the local CA exists, certificate and key, by the same rule
     * the Caddyfile follows: with only the certificate, mkcert cannot sign
     * and Caddy cannot either.
     *
     * @phpstan-impure
     */
    public function caExists(): bool
    {
        return $this->caddy->hasCa();
    }

    /** SHA-1 fingerprint in the uppercase form `security` prints. */
    public function caFingerprint(): ?string
    {
        if (! $this->caExists()) {
            return null;
        }

        $fingerprint = @openssl_x509_fingerprint((string) file_get_contents($this->caPath()), 'sha1');

        return $fingerprint ? strtoupper($fingerprint) : null;
    }

    /**
     * Create the CA without issuing a certificate. mkcert creates it on
     * first use, so it issues a throwaway one in a folder of the Dockyard
     * home that it then deletes. The router does not pick it up by itself:
     * Dockyard::createCa() reloads it.
     *
     * @throws DockyardException when mkcert is missing or fails, or another process still creates the CA after the wait
     */
    public function ensureCa(?callable $output = null): void
    {
        if ($this->caExists()) {
            return;
        }

        $this->paths->ensure();

        $this->creatingCa(function () use ($output): void {
            // Another process may have created it while this one waited.
            if ($this->caExists()) {
                return;
            }

            $throwaway = $this->paths->caBootstrap(bin2hex(random_bytes(4)));
            Paths::createFolder($throwaway, 0700);

            try {
                $result = $this->mkcert(['-cert-file', "{$throwaway}/bootstrap.pem", '-key-file', "{$throwaway}/bootstrap-key.pem", 'dockyard.invalid'], $output);
            } finally {
                File::deleteDirectory($throwaway);
            }

            if ($result->failed()) {
                throw DockyardException::commandFailed('mkcert failed', $result);
            }
        });
    }

    /**
     * Make Firefox trust the CA, in every profile of the user, with
     * `mkcert -install` limited to Firefox's store: it needs no sudo. It
     * does nothing without Firefox, and without certutil (Homebrew's nss)
     * mkcert only prints how to get it.
     *
     * @throws DockyardException when mkcert is missing or fails
     */
    public function trustInFirefox(?callable $output = null): void
    {
        $result = $this->mkcert(['-install'], $output, trustStores: 'nss');

        if ($result->failed()) {
            throw DockyardException::commandFailed('Firefox could not be made to trust the certificate authority', $result);
        }
    }

    /**
     * Take the CA out of Firefox's store, in every profile of the user.
     *
     * @throws DockyardException when mkcert is missing or fails
     */
    public function untrustInFirefox(): void
    {
        $result = $this->mkcert(['-uninstall'], trustStores: 'nss');

        if ($result->failed()) {
            throw DockyardException::commandFailed('Firefox could not stop trusting the certificate authority', $result);
        }
    }

    /**
     * Run $run, which may have mkcert create the CA, while no other process
     * can: two creating it at once would each write a root, and the
     * certificate signed by the first would be left with a root that is
     * gone. With the CA in place it runs at once. When the lock is still
     * held after the wait, it runs only if the CA exists by then.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $run
     * @return TResult
     *
     * @throws DockyardException when another process still holds the lock and the CA is not there yet
     */
    private function creatingCa(Closure $run): mixed
    {
        if ($this->caExists()) {
            return $run();
        }

        $lock = FileLock::acquire($this->paths->caLock(), self::CA_WAIT_MILLISECONDS, inherited: false);

        if ($lock === null) {
            if ($this->caExists()) {
                return $run();
            }

            throw new DockyardException(Operations::busy());
        }

        try {
            return $run();
        } finally {
            $lock->release();
        }
    }

    /**
     * Run mkcert with the CA of the Dockyard home. Without $trustStores,
     * -install and -uninstall would touch every store, the system's
     * included. One that does not finish in time fails like one that exits
     * with an error.
     *
     * @param  list<string>  $arguments
     *
     * @throws DockyardException when mkcert is not installed or does not finish in time
     */
    private function mkcert(array $arguments, ?callable $output = null, ?string $trustStores = null): ProcessResult
    {
        $binary = $this->binary();

        try {
            return Process::env([
                'CAROOT' => $this->paths->caRoot(),
                'TRUST_STORES' => $trustStores ?? false,
                // The app opened from the Finder has no shell PATH, and mkcert calls certutil by name.
                'PATH' => implode(PATH_SEPARATOR, array_unique([...$this->searchPaths, ...BinaryFinder::SYSTEM_PATH])),
                // mkcert finds the Firefox profiles in the user's home.
                'HOME' => HomeDirectory::user(),
            ])
                ->path(HomeDirectory::user())
                ->timeout(self::TIMEOUT)
                ->run([$binary, ...$arguments], ProgressWriter::forProcess($output));
        } catch (ProcessTimedOutException) {
            throw DockyardException::timedOut('mkcert '.implode(' ', $arguments), self::TIMEOUT, 'mkcert');
        }
    }

    /**
     * @throws DockyardException when mkcert is not installed
     */
    private function binary(): string
    {
        if ($this->binary) {
            return $this->binary;
        }

        return BinaryFinder::find('mkcert', $this->searchPaths)
            ?? throw new DockyardException('mkcert is not installed. Install it with Homebrew: brew install mkcert nss.');
    }
}
