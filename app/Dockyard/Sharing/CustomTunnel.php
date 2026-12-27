<?php

namespace App\Dockyard\Sharing;

use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Support\DisplayName;
use App\Dockyard\Support\Message;
use App\Dockyard\Support\OptionalFile;
use App\Dockyard\Support\Paths;
use App\Dockyard\Support\PrivateFile;
use App\Models\Project;
use Illuminate\Support\Arr;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * The user's own settings for the tunnels of a project, one optional file
 * per provider (custom/<slug>.ngrok.yml, custom/<slug>.cloudflared.yml) in
 * the format of its program. Tunnel merges them with what Dockyard needs
 * each time the project is shared. Dockyard never rewrites a file once it
 * exists.
 */
final class CustomTunnel
{
    public function __construct(private readonly Paths $paths) {}

    /**
     * Create the file with a commented template when it is missing.
     */
    public function ensure(Project $project, ShareProvider $provider): string
    {
        $file = $this->paths->customTunnel($project->slug, $provider->program());

        if (! is_file($file)) {
            $this->paths->ensure();
            PrivateFile::put($file, $this->template($project, $provider));
        }

        return $file;
    }

    /**
     * What the file sets: nothing when it is missing or only holds comments.
     *
     * @return array<string, mixed>
     *
     * @throws DockyardException when it is not valid, or sets what sharing depends on
     */
    public function settings(string $slug, ShareProvider $provider): array
    {
        $file = $this->paths->customTunnel($slug, $provider->program());

        try {
            $settings = Yaml::parse((string) OptionalFile::read($file)) ?? [];
        } catch (ParseException $e) {
            // The snippet of the line may hold a credential.
            $e->setSnippet('');

            throw $this->invalid($file, Message::raw($e->getMessage()));
        }

        if (! is_array($settings) || ($settings !== [] && array_is_list($settings)) || ! $this->hasShape($settings)) {
            throw $this->invalid($file, new Message('it does not have the format of :program', ['program' => $provider->program()]));
        }

        if (count($settings['endpoints'] ?? []) > 1) {
            throw $this->invalid($file, new Message('a project has one address, so only one endpoint'));
        }

        $reserved = array_find($this->reserved($provider), fn (string $key) => Arr::has($settings, $key));

        if ($reserved !== null) {
            throw $this->invalid($file, new Message(':key cannot be set for a shared project', ['key' => str_replace('.0.', '.', $reserved)]));
        }

        return $settings;
    }

    /**
     * The ngrok authtoken of the project's own file, for a project of another
     * account, or null.
     */
    public function ngrokToken(string $slug): ?string
    {
        try {
            $token = $this->settings($slug, ShareProvider::Ngrok)['agent']['authtoken'] ?? null;
        } catch (DockyardException) {
            return null;
        }

        return is_string($token) && $token !== '' ? $token : null;
    }

    /**
     * Delete the user's files.
     */
    public function forget(string $slug): void
    {
        foreach (ShareProvider::cases() as $provider) {
            @unlink($this->paths->customTunnel($slug, $provider->program()));
        }
    }

    /**
     * Move the files when the folder is registered under a new name.
     *
     * @throws DockyardException when a file cannot be moved
     */
    public function rename(string $from, string $to): void
    {
        if ($from === $to) {
            return;
        }

        foreach (ShareProvider::cases() as $provider) {
            $source = $this->paths->customTunnel($from, $provider->program());
            $target = $this->paths->customTunnel($to, $provider->program());

            if (is_file($source) && ! @rename($source, $target)) {
                throw new DockyardException('The tunnel configuration could not be moved to :file.', ['file' => $target]);
            }
        }
    }

    /**
     * Whether what Dockyard merges into has the type it expects.
     *
     * @param  array<mixed>  $settings
     */
    private function hasShape(array $settings): bool
    {
        return is_array($settings['agent'] ?? [])
            && is_array($settings['endpoints'] ?? [])
            && array_is_list($settings['endpoints'] ?? [])
            && is_array($settings['endpoints'][0] ?? [])
            && is_array($settings['endpoints'][0]['upstream'] ?? []);
    }

    /**
     * What sharing depends on: where the tunnel goes, and the log its address
     * is read from. A Cloudflare tunnel of an account has no address in it.
     *
     * @return list<string>
     */
    private function reserved(ShareProvider $provider): array
    {
        return match ($provider) {
            ShareProvider::Cloudflare => ['url', 'tunnel', 'name', 'hostname', 'ingress', 'credentials-file', 'loglevel'],
            ShareProvider::Ngrok => ['tunnels', 'agent.log', 'agent.log_level', 'agent.log_format', 'endpoints.0.name', 'endpoints.0.upstream.url'],
        };
    }

    private function invalid(string $file, Message $error): DockyardException
    {
        return new DockyardException('The tunnel configuration :path is not valid: :error.', ['path' => $file, 'error' => $error]);
    }

    private function template(Project $project, ShareProvider $provider): string
    {
        // It goes into a comment: a line break in it would add live YAML.
        $name = DisplayName::clean($project->name);

        $example = match ($provider) {
            ShareProvider::Cloudflare => <<<'YAML'
# Options of `cloudflared tunnel`, without the dashes. Dockyard sets url and
# loglevel, and opens quick tunnels: tunnel, hostname and ingress do not work.
#
# While this file only holds comments, it is ignored. Example, for a network
# that blocks QUIC:
#
# protocol: http2
YAML,
            ShareProvider::Ngrok => <<<'YAML'
# The format of ngrok.yml: https://ngrok.com/docs/agent/config/v3
# One endpoint, whose name and upstream url Dockyard sets.
#
# While this file only holds comments, it is ignored. Example, with an address
# of your account and a password:
#
# endpoints:
#   - url: https://example.ngrok.app
#     traffic_policy:
#       on_http_request:
#         - actions:
#             - type: basic-auth
#               config:
#                 credentials:
#                   - "user:password"
YAML,
        };

        return <<<YAML
# Your own {$provider->label()} settings for {$name}. Dockyard never rewrites this file.
# They only apply to this project, from the next time you share it.
#
{$example}

YAML;
    }
}
