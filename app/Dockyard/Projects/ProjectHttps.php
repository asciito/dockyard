<?php

namespace App\Dockyard\Projects;

use App\Dockyard\Certificates\Certificates;
use App\Dockyard\Certificates\LocalCa;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Sharing\ProjectSharing;
use App\Dockyard\Support\Message;
use App\Dockyard\Support\Warnings;
use App\Models\Project;

/**
 * Turns HTTPS on and off for a project: its certificate and the Vite dev
 * servers that serve the same scheme. The local CA is LocalCa's.
 */
final class ProjectHttps
{
    public function __construct(
        private readonly ProjectPublisher $publisher,
        private readonly Certificates $certificates,
        private readonly LocalCa $ca,
        private readonly ViteServers $vite,
        private readonly ProjectSharing $sharing,
        private readonly Warnings $warnings,
    ) {}

    /**
     * Turn HTTPS on: issue the certificate, serve the site over https,
     * recreate the project's Vite servers, when it has containers, so they
     * use it too, and, last, ask macOS to trust the local CA if it does not
     * yet: a refusal is a warning, not a failure. HTTPS is saved only once
     * the certificate is issued, and the site is written again even when
     * issuing fails, so it never points at a certificate that is not there.
     *
     * @throws DockyardException
     */
    public function secure(string $slug, ?callable $output = null): Project
    {
        return $this->secureProject(Project::findBySlugOrFail($slug), $output);
    }

    /**
     * secure() for $project, already found.
     *
     * @throws DockyardException
     */
    private function secureProject(Project $project, ?callable $output): Project
    {
        $issued = false;

        try {
            $this->certificates->issue($project, $output);
            $issued = true;
            $this->endShare($project, https: true);
            $project->update(['https' => true]);
        } finally {
            $this->publisher->publish($project, certificateIssued: $issued);
        }

        $this->vite->restart($project, $output);
        $this->ca->askToTrust($output);

        return $project;
    }

    /**
     * Turn HTTPS off: the site is served over http and the project's Vite
     * servers are recreated without TLS. The certificate stays, for when
     * HTTPS is turned on again.
     */
    public function unsecure(string $slug): Project
    {
        $project = Project::findBySlugOrFail($slug);
        $this->endShare($project, https: false);
        $project->update(['https' => false]);
        $this->publisher->publish($project);
        $this->vite->restart($project);

        return $project;
    }

    /**
     * Issue a new certificate over the old one with secure(), when the
     * project uses HTTPS: if issuing fails, the old one keeps being served.
     * Without HTTPS, the certificate is only deleted.
     *
     * @throws DockyardException
     */
    public function regenerateCertificate(string $slug, ?callable $output = null): Project
    {
        $project = Project::findBySlugOrFail($slug);

        if ($project->https) {
            return $this->secureProject($project, $output);
        }

        $this->certificates->delete($slug);

        return $project;
    }

    /**
     * Stop sharing the project when its scheme is about to change: the
     * gateway of a share reaches the site on the one it started with.
     */
    private function endShare(Project $project, bool $https): void
    {
        if ($project->https === $https || $this->sharing->current($project->slug) === null) {
            return;
        }

        $this->sharing->stop($project->slug);
        $this->warnings->add(new Message(':name is not shared any more, because its HTTPS changed. Share it again.', ['name' => $project->name]));
    }
}
