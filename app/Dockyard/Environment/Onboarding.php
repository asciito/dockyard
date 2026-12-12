<?php

namespace App\Dockyard\Environment;

use App\Dockyard\Settings;
use App\Dockyard\Support\JsonFile;
use App\Dockyard\Support\Paths;

/**
 * Whether the main window has to show the setup assistant: until it is
 * completed, once per installation, and again when opening Dockyard found
 * a mandatory check failing. Then the assistant opens on that check, even
 * if it was completed, until the check passes.
 */
class Onboarding
{
    public function __construct(
        private readonly Settings $settings,
        private readonly Paths $paths,
    ) {}

    public function isCompleted(): bool
    {
        return $this->settings->onboardingCompleted();
    }

    public function complete(): void
    {
        $this->settings->completeOnboarding();
        $this->clearPending();
    }

    /**
     * The mandatory check the last launch found failing, or null.
     */
    public function pendingCheck(): ?CheckId
    {
        $pending = JsonFile::read($this->paths->setupNeeded());

        return CheckId::tryFrom((string) ($pending['check'] ?? ''));
    }

    /**
     * Open the assistant on $check until it passes.
     */
    public function needsAttention(CheckId $check): void
    {
        $this->paths->ensure();
        JsonFile::write($this->paths->setupNeeded(), ['check' => $check->value]);
    }

    public function clearPending(): void
    {
        @unlink($this->paths->setupNeeded());
    }

    /**
     * Whether the window shows the assistant instead of its sections.
     */
    public function isNeeded(): bool
    {
        return ! $this->isCompleted() || $this->pendingCheck() !== null;
    }
}
