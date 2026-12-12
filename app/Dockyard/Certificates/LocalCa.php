<?php

namespace App\Dockyard\Certificates;

use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Host\Host;
use App\Dockyard\Projects\ProjectPublisher;
use App\Dockyard\Projects\ViteServers;
use App\Dockyard\Router\Router;
use App\Dockyard\Support\Message;
use App\Dockyard\Support\ProgressWriter;
use App\Dockyard\Support\Warnings;
use App\Models\Project;

/**
 * The life of the local CA that signs the projects' certificates: creating
 * it, the trust of macOS and Firefox in it, replacing it and deleting it.
 */
final class LocalCa
{
    public function __construct(
        private readonly Certificates $certificates,
        private readonly ProjectPublisher $publisher,
        private readonly ViteServers $vite,
        private readonly Host $host,
        private readonly Router $router,
        private readonly Warnings $warnings,
    ) {}

    /**
     * Whether the local CA exists, certificate and key.
     */
    public function exists(): bool
    {
        return $this->certificates->caExists();
    }

    /**
     * Where the certificate of the local CA is, whether it exists or not.
     */
    public function path(): string
    {
        return $this->certificates->caPath();
    }

    /**
     * The SHA-1 fingerprint of the local CA, as macOS shows it, or null
     * before it exists.
     */
    public function fingerprint(): ?string
    {
        return $this->certificates->caFingerprint();
    }

    /**
     * Create the local CA and reload the router, which restarts Caddy
     * because its certificate storage changes with the CA (Router::reload()).
     * A rejected reload is a warning: the CA is in place either way.
     *
     * @throws DockyardException when mkcert cannot create it
     */
    public function create(?callable $output = null): void
    {
        $this->certificates->ensureCa($output);
        $this->router->reloadQuietly();
    }

    /**
     * Ask macOS to trust the local CA, with its native password dialog, so
     * browsers accept the certificates, and then Firefox, which keeps its
     * own store. macOS is not asked again when it already trusts the CA.
     * Firefox refusing is a warning: macOS already trusts it.
     *
     * @throws DockyardException when there is no CA, or macOS does not trust it, e.g. the user cancels the dialog
     */
    public function trust(?callable $output = null): void
    {
        if (! $this->certificates->caExists()) {
            throw new DockyardException('There is no local certificate authority yet. Create it first.');
        }

        if ($this->needsTrust()) {
            ProgressWriter::to($output)->line('Asking macOS to trust the local certificate authority (enter your password in the dialog)…');

            $this->host->trustCa($this->certificates->caPath());
        }

        try {
            $this->certificates->trustInFirefox($output);
        } catch (DockyardException $e) {
            $this->warnings->add(new Message('macOS trusts the local CA, but Firefox does not. :reason', ['reason' => $e->reason]));
        }
    }

    /**
     * Take the local CA out of macOS's trust settings, the login keychain
     * and Firefox's store. Nothing happens when there is no CA, and each
     * step can fail without stopping the other.
     */
    public function untrust(): void
    {
        if (! $this->certificates->caExists()) {
            return;
        }

        $this->host->untrustCa($this->certificates->caPath(), $this->certificates->caFingerprint());

        try {
            $this->certificates->untrustInFirefox();
        } catch (DockyardException $e) {
            $this->warnings->add(new Message('Firefox still trusts the local CA. :reason', ['reason' => $e->reason]));
        }
    }

    /**
     * Replace the local CA with a new one, for when its key may be in the
     * wrong hands: macOS and Firefox stop trusting the old one, it is
     * deleted with every certificate it signed, the new one issues the
     * certificates of the projects with HTTPS, Caddy forgets those the old
     * one signed, and macOS is asked to trust the new one. The sites are
     * written again even when a step fails, so none points at a certificate
     * that is gone (they fall back to HTTP).
     *
     * @throws DockyardException when mkcert cannot create the CA or issue a certificate
     */
    public function rotate(?callable $output = null): void
    {
        $progress = ProgressWriter::to($output);
        $secured = Project::query()->where('https', true)->orderBy('slug')->get();

        $progress->line('Removing the trust in the current certificate authority…');
        $this->untrust();
        $this->certificates->deleteCa();

        try {
            $progress->line('Creating a new certificate authority…');
            $this->certificates->ensureCa($output);

            foreach ($secured as $project) {
                $progress->line("Issuing a new certificate for {$project->name}…");
                $this->certificates->issue($project, $output);
            }
        } finally {
            $this->publisher->sync();
        }

        $this->afterChange($secured->all(), $output);

        try {
            $this->trust($output);
        } catch (DockyardException $e) {
            $this->warnings->add(new Message('The new certificate authority is ready, but browsers will warn until macOS trusts it. :reason Retry from Settings → Trust, or run `dockyard trust`.', ['reason' => $e->reason]));
        }
    }

    /**
     * Delete the local CA for good: macOS and Firefox stop trusting it, it
     * is deleted with every certificate it signed, and Caddy forgets those
     * it signed. Projects with HTTPS are served over HTTP until a new CA
     * issues their certificates.
     */
    public function remove(?callable $output = null): void
    {
        $secured = Project::query()->where('https', true)->orderBy('slug')->get();

        ProgressWriter::to($output)->line('Removing the trust in the certificate authority…');
        $this->untrust();
        $this->certificates->deleteCa();
        $this->publisher->sync();

        $this->afterChange($secured->all(), $output);
    }

    /**
     * What follows a new CA or none: the Vite servers of $secured pick up
     * the change, and Caddy deletes the certificates an old CA signed. A
     * failure there is a warning: the CA already changed.
     *
     * @param  list<Project>  $secured  the projects with HTTPS
     */
    private function afterChange(array $secured, ?callable $output): void
    {
        foreach ($secured as $project) {
            $this->vite->restart($project, $output);
        }

        try {
            $this->router->forgetOldCaStorage($output);
        } catch (DockyardException $e) {
            $this->warnings->add($e->reason);
        }
    }

    /**
     * Whether there is a local CA that macOS does not trust yet.
     */
    public function needsTrust(): bool
    {
        return $this->certificates->caExists() && ! $this->isTrusted();
    }

    /**
     * Whether the local CA exists and macOS trusts it. It asks macOS each
     * time.
     */
    private function isTrusted(): bool
    {
        return $this->host->isCaTrusted($this->certificates->caExists() ? $this->certificates->caPath() : null);
    }

    /**
     * trust() as the last step of something that already worked: the
     * certificate is in place, so a refusal leaves a warning and the rest
     * stands.
     */
    public function askToTrust(?callable $output = null): void
    {
        try {
            $this->trust($output);
        } catch (DockyardException $e) {
            $this->warnings->add(new Message('The certificate is ready, but browsers will warn until macOS trusts the local CA. :reason Retry from Settings → Trust, or run `dockyard ca`.', ['reason' => $e->reason]));
        }
    }
}
