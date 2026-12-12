<?php

namespace App\Dockyard\Host;

use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Host\Concerns\RunsMacOSCommands;
use App\Dockyard\Operations\Slow;
use App\Dockyard\Support\Message;

/**
 * Installs files and packages that may need administrator rights: the
 * `dockyard` script and macOS packages. Privileged steps go through the
 * native administrator prompt (osascript), and what they install travels
 * inside the privileged command itself, never through a file a user process
 * could swap while the prompt is open.
 */
class PrivilegedInstaller
{
    use RunsMacOSCommands;

    /**
     * Install the `dockyard` script at $target, asking for administrator
     * rights only when its folder needs them.
     *
     * @throws DockyardException when the file cannot be written, or the prompt is cancelled or the command fails
     */
    #[Slow]
    public function installCli(string $target, string $contents): void
    {
        $this->installFile($contents, $target, '755', 'Dockyard wants to install the `dockyard` command.');
    }

    /**
     * Install the macOS package at $path after the administrator prompt.
     * Root runs its scripts, so only a package Gatekeeper accepts (signed
     * with a Developer ID and notarized by Apple) is installed. Root checks
     * it again on its own copy: the file in the user's folder could be
     * swapped while the prompt is open.
     *
     * @throws DockyardException when macOS refuses the package, the prompt is cancelled or a step does not finish in time
     */
    #[Slow]
    public function installPackage(string $path, string $prompt): void
    {
        if ($this->run(['spctl', '--assess', '--type', 'install', $path], timeout: 60)->failed()) {
            throw new DockyardException('macOS does not trust the package :package, so it was not installed.', ['package' => basename($path)]);
        }

        $this->runAsAdmin(sprintf(
            'dir=$(mktemp -d) && cp %1$s "$dir/package.pkg" && spctl --assess --type install "$dir/package.pkg" && installer -pkg "$dir/package.pkg" -target /; status=$?; rm -rf "$dir"; exit $status',
            escapeshellarg($path),
        ), $prompt, timeout: 900);
    }

    /**
     * Install $contents at $target with $mode. When the folder needs
     * administrator rights, the contents travel inside the privileged
     * command itself (base64) and are written to a temporary file that root
     * creates next to the target: nothing a user process could swap while
     * the password prompt is open.
     *
     * @throws DockyardException when the file cannot be written, or the prompt is cancelled or the command fails
     */
    private function installFile(string $contents, string $target, string $mode, string $prompt): void
    {
        if (! preg_match('/^[0-7]{3}$/', $mode)) {
            throw new DockyardException('[:mode] is not a file mode.', ['mode' => $mode]);
        }

        $dir = dirname($target);

        if ((is_dir($dir) && is_writable($dir)) && (! file_exists($target) || is_writable($target))) {
            if (@file_put_contents($target, $contents) === false || ! @chmod($target, octdec($mode))) {
                throw new DockyardException('Dockyard could not write :path.', ['path' => $target]);
            }

            return;
        }

        $this->runAsAdmin(sprintf(
            'mkdir -p %1$s && tmp=$(mktemp %2$s) && printf %%s %3$s | base64 --decode > "$tmp" && chmod %4$s "$tmp" && mv -f "$tmp" %5$s',
            escapeshellarg($dir),
            escapeshellarg($dir.'/.dockyard.XXXXXX'),
            escapeshellarg(base64_encode($contents)),
            $mode,
            escapeshellarg($target),
        ), $prompt);
    }

    /**
     * Run the shell $command as root, after the administrator prompt.
     *
     * @throws DockyardException when the prompt is cancelled or not answered in time, or the command fails
     */
    private function runAsAdmin(string $command, string $prompt, int $timeout = 120): void
    {
        $quote = fn (string $value) => '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], $value).'"';

        // The script, with what it installs, is too long to show: the timeout names osascript alone.
        $result = $this->run([
            'osascript', '-e',
            "do shell script {$quote($command)} with prompt {$quote($prompt)} with administrator privileges",
        ], $timeout, shown: 'osascript');

        if ($result->failed()) {
            $error = trim($result->errorOutput());

            throw new DockyardException(str_contains($error, '-128') ? new Message('The administrator prompt was cancelled.') : new Message('The privileged command failed: :error', ['error' => $error]));
        }
    }
}
