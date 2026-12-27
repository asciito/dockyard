<?php

namespace App\Livewire\Projects\Show;

use App\Dockyard\Dockyard;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Operations\OperationLabel;
use App\Dockyard\Operations\OperationRequest;
use App\Dockyard\Sharing\Share;
use App\Dockyard\Sharing\ShareableService;
use App\Dockyard\Sharing\ShareProvider;
use App\Dockyard\Support\RunState;
use App\Models\Project;
use App\View\PathMask;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;

/**
 * The card of the General tab that shares the project on the internet: the
 * public address while it is shared, and the dialog that asks which services
 * to share and who opens the tunnel.
 */
class Sharing extends Tab
{
    /** Whether the dialog is open. */
    public bool $choosing = false;

    /** @var list<string> */
    public array $services = [];

    public string $provider = ShareProvider::Cloudflare->value;

    /** The ngrok authtoken being typed; it is saved and forgotten on sharing. */
    public string $token = '';

    public function choose(Dockyard $dockyard): void
    {
        $this->resetValidation();
        $this->services = $dockyard->suggestedShare($this->project());
        $this->token = '';
        $installed = $dockyard->tunnels();

        if (! in_array(ShareProvider::tryFrom($this->provider), $installed, true)) {
            $this->provider = ($installed[0] ?? ShareProvider::Cloudflare)->value;
        }

        $this->choosing = true;
    }

    /**
     * Share the chosen services in the background. What can be refused at
     * once stays in the dialog, on its field.
     */
    public function share(Dockyard $dockyard): void
    {
        $this->validate([
            'provider' => [Rule::enum(ShareProvider::class)],
            'services' => ['array'],
            'services.*' => ['string'],
        ]);

        $provider = ShareProvider::from($this->provider);

        if ($provider->needsToken() && ($this->token !== '' || ! $dockyard->hasNgrokToken($this->project()))) {
            try {
                $dockyard->saveNgrokToken($this->token);
            } catch (DockyardException $e) {
                $this->addError('token', $e->localized());

                return;
            }
        }

        try {
            $dockyard->assertCanShare($this->project(), $provider, $this->services);
        } catch (DockyardException $e) {
            $this->addError('services', $e->localized());

            return;
        }

        $this->token = '';
        $this->choosing = false;
        $this->operateOnProject(OperationLabel::Sharing, OperationRequest::shareCommand($this->slug, $provider->value, $this->services));
    }

    public function stopSharing(): void
    {
        $this->operateOnProject(OperationLabel::StoppingShare, ['dockyard:share', '--', 'stop', $this->slug]);
    }

    /**
     * Open the public address, or the one of a shared subdomain. The client
     * only names the subdomain; the address is the one Dockyard keeps.
     */
    public function openShare(Dockyard $dockyard, ?string $host = null): void
    {
        $share = $dockyard->currentShare($this->project());

        if ($share !== null && ($host === null || in_array($host, $share->hosts, true))) {
            $this->openWebsite($host === null ? $share->url : $share->hostUrl($host));
        }
    }

    /**
     * Open the project's own settings for the chosen tunnel (created from a template).
     */
    public function editTunnel(Dockyard $dockyard): void
    {
        $provider = ShareProvider::tryFrom($this->provider) ?? ShareProvider::Cloudflare;

        $this->attempt(fn () => $dockyard->openInEditor($dockyard->editableTunnel($this->slug, $provider)));
    }

    public function openTokenPage(): void
    {
        $this->openWebsite(ShareProvider::NGROK_TOKEN_PAGE);
    }

    public function render(Dockyard $dockyard): View
    {
        $project = $this->project();
        $provider = ShareProvider::tryFrom($this->provider) ?? ShareProvider::Cloudflare;
        $share = $dockyard->currentShare($project);

        return view('livewire.projects.show.sharing', [
            'project' => $project,
            'share' => $share,
            'addresses' => $share === null ? [] : $this->addresses($share, $project),
            'running' => in_array($dockyard->status($project)->state, [RunState::Running, RunState::Partial], true),
            'shareable' => $this->choosing ? $this->options($dockyard, $project) : [],
            'tunnels' => array_map(fn (ShareProvider $tunnel) => [
                'value' => $tunnel->value,
                'name' => $tunnel->label(),
                'icon' => $tunnel === ShareProvider::Ngrok ? 'key' : 'globe-alt',
                'description' => $tunnel->description()->localized(),
            ], $dockyard->tunnels()),
            'asksToken' => $this->choosing && $provider->needsToken() && ! $dockyard->hasNgrokToken($project),
            'tunnelName' => $provider->label(),
            'customPath' => PathMask::mask($dockyard->customTunnelPath($project->slug, $provider)),
            'poll' => $this->poll(),
        ]);
    }

    /**
     * The public addresses of the share: the one of the site, then one per shared subdomain.
     *
     * @return list<array{host: string|null, label: string, site: string, url: string}>
     */
    private function addresses(Share $share, Project $project): array
    {
        $site = ['host' => null, 'label' => __('Address'), 'site' => $project->name, 'url' => $share->url];

        return [$site, ...array_map(fn (string $host) => [
            'host' => $host,
            'label' => "{$host}.{$project->domain()}",
            'site' => "{$host}.{$project->domain()}",
            'url' => $share->hostUrl($host),
        ], $share->hosts)];
    }

    /**
     * The services the dialog offers, with what each one is for.
     *
     * @return list<array{name: string, web: bool, description: string}>
     */
    private function options(Dockyard $dockyard, Project $project): array
    {
        return array_map(fn (ShareableService $service) => [
            'name' => $service->name,
            'web' => $service->web,
            'description' => match (true) {
                $service->web => __(':domain · always shared', ['domain' => $project->domain()]),
                $service->host !== null => "{$service->host}.{$project->domain()}",
                default => __('Vite: the styles and scripts of the pages'),
            },
        ], $dockyard->shareableServices($project));
    }
}
