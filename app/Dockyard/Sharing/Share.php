<?php

namespace App\Dockyard\Sharing;

/**
 * A project shared on the internet: at which address, through whom and with
 * which services. It is what the state file of the share keeps.
 */
final readonly class Share
{
    /**
     * @param  list<string>  $services
     * @param  list<string>  $hosts  the subdomains shared under GatewayConfig::PREFIX
     */
    public function __construct(
        public string $slug,
        public ShareProvider $provider,
        public string $url,
        public array $services,
        public array $hosts = [],
    ) {}

    /**
     * The address of the shared subdomain $host.
     */
    public function hostUrl(string $host): string
    {
        return $this->url.GatewayConfig::PREFIX."{$host}/";
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'provider' => $this->provider->value,
            'url' => $this->url,
            'services' => $this->services,
            'hosts' => $this->hosts,
        ];
    }

    /**
     * The share a state file describes, or null when it describes none.
     *
     * @param  array<array-key, mixed>  $state
     */
    public static function fromArray(string $slug, array $state): ?self
    {
        $provider = ShareProvider::tryFrom((string) ($state['provider'] ?? ''));
        $url = $state['url'] ?? null;

        if ($provider === null || ! is_string($url) || ! str_starts_with($url, 'https://')) {
            return null;
        }

        return new self($slug, $provider, $url, self::strings($state['services'] ?? []), self::strings($state['hosts'] ?? []));
    }

    /**
     * @return list<string>
     */
    private static function strings(mixed $values): array
    {
        return array_values(array_filter((array) $values, is_string(...)));
    }
}
