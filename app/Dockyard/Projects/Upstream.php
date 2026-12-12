<?php

namespace App\Dockyard\Projects;

use App\Dockyard\Compose\ComposeReport;
use App\Dockyard\Compose\PortMapping;
use App\Dockyard\Detection\DetectedStack;
use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Support\ServiceSource;
use App\Models\Project;

/**
 * Where the router sends a project's requests: its web service, the port
 * that service listens on inside the container, and who chose them.
 */
final readonly class Upstream
{
    public function __construct(
        public string $service,
        public int $port,
        public ServiceSource $source,
    ) {}

    /**
     * The service and port given (the user's choice), or the ones the project
     * already had while the compose still fits them, or the ones the compose
     * suggests.
     */
    public static function resolve(ComposeReport $report, DetectedStack $stack, ?Project $existing, ?string $service, ?int $port): self
    {
        $chosen = $service !== null || $port !== null;
        $service ??= self::defaultService($report, $existing);

        self::assertRoutable($report, $service);

        if ($port === null) {
            $port = self::defaultPort($report, $stack, $existing, $service);
            self::assertPort($port);
        }

        return new self($service, $port, $chosen ? ServiceSource::User : self::source($report, $existing, $service, $port));
    }

    /**
     * Refuse a service the compose file does not have, or one with
     * `network_mode`, which cannot join the shared network.
     *
     * @throws DockyardException
     */
    public static function assertRoutable(ComposeReport $report, ?string $service): void
    {
        if (! in_array($service, $report->serviceNames(), true)) {
            throw new DockyardException('The compose file has no service named [:service].', ['service' => $service]);
        }

        $networkMode = $report->services[$service]['network_mode'];

        if ($networkMode !== null) {
            throw new DockyardException(ComposeReport::isolated($service, $networkMode));
        }
    }

    public static function assertPort(int $port): void
    {
        if (PortMapping::port($port) === null) {
            throw new DockyardException('The port must be between 1 and 65535.');
        }
    }

    private static function defaultService(ComposeReport $report, ?Project $existing): ?string
    {
        $kept = $existing?->webService?->name;

        if ($kept !== null && in_array($kept, $report->serviceNames(), true)) {
            return $kept;
        }

        return $report->suggestedService;
    }

    /**
     * The port the project already had for $service; otherwise the one the
     * compose declares for it, the framework's usual port, or 80.
     */
    private static function defaultPort(ComposeReport $report, DetectedStack $stack, ?Project $existing, string $service): int
    {
        $web = $existing?->webService;

        if ($web !== null && $web->name === $service && $web->port !== null) {
            return $web->port;
        }

        return $report->declaredPort($service) ?? $stack->defaultPort ?? 80;
    }

    /**
     * Who chose a service and port nobody gave: whoever chose the ones the
     * project keeps, or else the `dockyard.*` labels of the service, when it
     * has them, or Dockyard's detection.
     */
    private static function source(ComposeReport $report, ?Project $existing, string $service, int $port): ServiceSource
    {
        $web = $existing?->webService;

        if ($web !== null && $web->name === $service && $web->port === $port) {
            return $web->source;
        }

        $summary = $report->services[$service];

        return $summary['label_service'] || $summary['label_port'] !== null ? ServiceSource::Label : ServiceSource::Detected;
    }
}
