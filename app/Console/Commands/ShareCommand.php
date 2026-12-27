<?php

namespace App\Console\Commands;

use App\Dockyard\Dockyard;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Sharing\Share;
use App\Dockyard\Sharing\ShareableService;
use App\Dockyard\Sharing\ShareProvider;
use App\Models\Project;

use function Laravel\Prompts\multiselect;
use function Laravel\Prompts\password;
use function Laravel\Prompts\select;

/**
 * Shares a running project on the internet, at one public address for the
 * services the user chooses: `start`, `stop` and `status`. The tunnel stays
 * open after the command ends. `login` keeps the authtoken of an ngrok
 * account.
 */
class ShareCommand extends DockyardCommand
{
    protected $signature = 'dockyard:share
        {action=start : start, stop, status or login (the authtoken of your ngrok account)}
        {--service=* : Service to share; repeat it for several (default: ask, or every one a browser reaches)}
        {--provider= : Who opens the tunnel: cloudflare or ngrok (default: the installed one; with both, ask or cloudflare)}
        {--json : Print JSON (status)}';

    protected array $sharedParameters = ['slug', 'cwd', 'operation'];

    protected $description = 'Share a running project on the internet through Cloudflare Tunnel or ngrok, or stop sharing it';

    public function handle(Dockyard $dockyard): int
    {
        return $this->dispatchAction([
            'start' => ['Project shared', fn () => $this->start($dockyard)],
            'stop' => ['Project no longer shared', fn () => $this->stop($dockyard)],
            'status' => ['Share shown', fn () => $this->status($dockyard)],
            'login' => ['ngrok authtoken saved', fn () => $this->login($dockyard)],
        ]);
    }

    private function start(Dockyard $dockyard): string
    {
        $project = $this->project();
        $services = $this->chooseServices($dockyard, $project);
        $provider = $this->chooseProvider($dockyard);

        if ($provider->needsToken() && ! $dockyard->hasNgrokToken($project) && $this->hasTerminal()) {
            $this->login($dockyard);
        }

        $dockyard->assertCanShare($project, $provider, $services);

        // After asking, so the app is not kept waiting while the user chooses.
        $project = $this->holdProject($project->slug);
        // Ctrl-C, or the app cancelling the operation: who cancels it writes its result.
        $this->trap([SIGINT, SIGTERM, SIGHUP], function () use ($dockyard, $project): never {
            $dockyard->abandonShare($project->slug);

            exit(self::FAILURE);
        });
        $share = $this->streaming("Sharing {$project->name}", fn (callable $output) => $dockyard->share($project->slug, $provider, $services, $output));

        $this->show($project, $share);
        $this->components->warn('Anyone with the address can open it, and see its errors in detail, until you run `dockyard share stop`.');

        return "{$project->name} shared at {$share->url}";
    }

    private function stop(Dockyard $dockyard): string
    {
        $project = $this->holdProject();
        $this->streaming("Stopping the sharing of {$project->name}", function (callable $output) use ($dockyard, $project): void {
            $dockyard->stopSharing($project->slug, $output);
        });
        $this->components->info("{$project->name} is not shared any more.");

        return "{$project->name} no longer shared";
    }

    private function status(Dockyard $dockyard): void
    {
        $project = $this->project();
        $share = $dockyard->currentShare($project);

        if ($this->wantsJson()) {
            $this->json($share?->toArray());

            return;
        }

        if ($share === null) {
            $this->components->info("{$project->name} is not shared.");

            return;
        }

        $this->show($project, $share);
    }

    /**
     * Ask for the authtoken as ngrok gives it. It is never an argument: it
     * would stay in the history of the shell.
     *
     * @throws DockyardException without a terminal, or when it does not look like an authtoken
     */
    private function login(Dockyard $dockyard): void
    {
        if (! $this->hasTerminal()) {
            throw new DockyardException('`dockyard share login` asks for the authtoken in a terminal, and there is none.');
        }

        $dockyard->saveNgrokToken(password(
            'Authtoken of your ngrok account',
            required: true,
            hint: 'Copy it from '.ShareProvider::NGROK_TOKEN_PAGE,
        ));
        $this->components->info('Saved the ngrok authtoken.');
    }

    /**
     * The services to share: those of --service, the ones the user chooses
     * in a terminal, or the suggested ones.
     *
     * @return list<string>
     */
    private function chooseServices(Dockyard $dockyard, Project $project): array
    {
        $given = array_values(array_map(strval(...), (array) $this->option('service')));

        if ($given !== []) {
            return $given;
        }

        $shareable = $dockyard->shareableServices($project);
        $suggested = $dockyard->suggestedShare($project);

        if (count($shareable) < 2 || ! $this->hasTerminal()) {
            return $suggested;
        }

        $options = [];

        foreach ($shareable as $service) {
            $options[$service->name] = $service->name.' → '.$this->purpose($project, $service);
        }

        return array_values(array_map(strval(...), multiselect(
            "Which services of {$project->name} do you want to share?",
            options: $options,
            default: $suggested,
            hint: 'The web service is always shared. Databases and queues need no sharing: these reach them inside Docker.',
        )));
    }

    /**
     * The provider of --provider, or the installed one. It asks only when
     * both are.
     *
     * @throws DockyardException when --provider names none, or none is installed
     */
    private function chooseProvider(Dockyard $dockyard): ShareProvider
    {
        $given = $this->option('provider');

        if ($given !== null) {
            return ShareProvider::tryFrom((string) $given)
                ?? throw new DockyardException('Unknown provider [:provider]. Use cloudflare or ngrok.', ['provider' => (string) $given]);
        }

        $installed = $dockyard->tunnels();

        if ($installed === []) {
            throw new DockyardException('There is no tunnel to share with. Choose Cloudflare Tunnel or ngrok in the Share step of the assistant: Settings → Environment → Open the assistant.');
        }

        if (count($installed) === 1 || ! $this->hasTerminal()) {
            return $installed[0];
        }

        return ShareProvider::from((string) select('Who opens the tunnel?', [
            ShareProvider::Cloudflare->value => 'Cloudflare Tunnel: no account, a new address each time',
            ShareProvider::Ngrok->value => 'ngrok: with your account, always the same address',
        ], default: ShareProvider::Cloudflare->value));
    }

    private function show(Project $project, Share $share): void
    {
        $this->components->info("{$project->name} is shared at {$share->url}");

        foreach ($share->hosts as $host) {
            $this->components->twoColumnDetail("{$host}.{$project->domain()}", $share->hostUrl($host));
        }

        $this->components->twoColumnDetail('Services', implode(', ', $share->services));
        $this->components->twoColumnDetail('Tunnel', $share->provider->label());
    }

    private function purpose(Project $project, ShareableService $service): string
    {
        return match (true) {
            $service->web => $project->domain(),
            $service->host !== null => "{$service->host}.{$project->domain()}",
            default => 'Vite',
        };
    }
}
