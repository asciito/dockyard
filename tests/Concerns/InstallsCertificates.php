<?php

namespace Tests\Concerns;

use App\Dockyard\Dockyard;
use App\Dockyard\Support\Paths;
use Illuminate\Support\Facades\Process;

/**
 * Certificates and the local CA in the Dockyard home.
 */
trait InstallsCertificates
{
    /**
     * Give a project the fixture certificate from tests/Fixtures/certs (for
     * shop.localhost and *.shop.localhost, valid until 2126), with a
     * placeholder key.
     */
    protected function installCertificate(string $slug = 'shop'): void
    {
        $paths = app(Paths::class);
        $paths->ensure();
        copy(dirname(__DIR__).'/Fixtures/certs/shop.pem', $paths->certificate($slug));
        file_put_contents($paths->certificateKey($slug), 'key');
    }

    /**
     * Give Dockyard a local CA, a placeholder certificate and key.
     */
    protected function installCa(): void
    {
        $paths = app(Paths::class);
        $paths->ensure();
        file_put_contents($paths->caCertificate(), 'cert');
        file_put_contents($paths->caKey(), 'key');
    }

    /**
     * Process results, for fakeDocker(), of the certificate tools: every
     * mkcert command and every `security` command (the macOS keychain)
     * succeeds with no output. Results listed before these win.
     *
     * @return array<string, mixed>
     */
    protected function certificateTools(): array
    {
        return [
            $this->mkcertCommand() => Process::result(),
            "'security' *" => Process::result(),
        ];
    }

    /**
     * Pattern of the mkcert commands whose arguments match $arguments.
     */
    protected function mkcertCommand(string $arguments = '*'): string
    {
        return "'".config('dockyard.mkcert_binary')."' {$arguments}";
    }

    /**
     * Process results, for fakeDocker(), of a CA that macOS does not trust
     * and a trust dialog the user cancels.
     *
     * @return array<string, mixed>
     */
    protected function cancelledTrustDialog(): array
    {
        return [
            '*verify-cert*' => Process::result(exitCode: 1),
            '*add-trusted-cert*' => Process::result(errorOutput: 'User canceled', exitCode: 1),
        ];
    }
}
