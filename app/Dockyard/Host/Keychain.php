<?php

namespace App\Dockyard\Host;

use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Host\Concerns\RunsMacOSCommands;
use App\Dockyard\Operations\Slow;
use App\Dockyard\Support\HomeDirectory;
use App\Dockyard\Support\Message;
use Illuminate\Support\Facades\Process;

/**
 * The local CA in macOS's trust: whether macOS trusts it, and trusting it or
 * taking that trust away in the user's login keychain. Trusting runs as the
 * user, never through the administrator prompt: macOS only authorizes it
 * from the user's own session.
 */
class Keychain
{
    use RunsMacOSCommands;

    /**
     * Whether macOS actually trusts the CA for TLS. Being in a keychain is not
     * enough: a certificate without trust settings is still rejected by
     * browsers, so ask the trust evaluation itself (exit code 0 = trusted),
     * for the SSL policy the CA is trusted for.
     */
    public function isCaTrusted(?string $path): bool
    {
        if ($path === null || ! is_file($path)) {
            return false;
        }

        return Process::timeout(15)->run(['security', 'verify-cert', '-c', $path, '-p', 'ssl', '-L', '-q'])->successful();
    }

    /**
     * Trust the CA as the current user, in the login keychain. macOS asks for
     * the password in its own dialog. Running this as root (osascript with
     * administrator privileges) adds the certificate but silently fails to
     * set the trust, because that context cannot show the authorization UI.
     * The trust covers TLS servers only, not code signing or email.
     *
     * @throws DockyardException when macOS does not trust it, the user cancels or the dialog does not close in time
     */
    #[Slow]
    public function trustCa(string $path): void
    {
        $result = $this->run(['security', 'add-trusted-cert', '-r', 'trustRoot', '-p', 'ssl', '-k', $this->loginKeychain(), $path], timeout: 300);

        if ($result->failed()) {
            $error = trim($result->errorOutput() ?: $result->output());

            throw new DockyardException(str_contains($error, 'canceled') || str_contains($error, 'cancelled')
                ? new Message('Trusting the certificate authority was cancelled.')
                : new Message('macOS did not trust the certificate authority: :error', ['error' => $error]));
        }

        if (! $this->isCaTrusted($path)) {
            throw new DockyardException('The certificate authority was added to the keychain, but macOS still does not trust it. Open Keychain Access, find "mkcert development CA" and set "When using this certificate" to "Always Trust".');
        }
    }

    /**
     * Take the CA at $path out of macOS's trust settings and delete the
     * certificate with the SHA-1 $fingerprint from the login keychain. Each
     * step can fail on its own (the user cancels, it was not there, it does
     * not finish in time) without stopping the other. Without a fingerprint
     * nothing is deleted from the keychain: `security` would take an empty
     * one for a match it does not mean.
     */
    #[Slow]
    public function untrustCa(string $path, ?string $fingerprint): void
    {
        $this->succeeds(['security', 'remove-trusted-cert', $path], timeout: 300);

        if ($fingerprint !== null && $fingerprint !== '') {
            $this->succeeds(['security', 'delete-certificate', '-Z', $fingerprint, $this->loginKeychain()], timeout: 30);
        }
    }

    private function loginKeychain(): string
    {
        return HomeDirectory::user().'/Library/Keychains/login.keychain-db';
    }
}
