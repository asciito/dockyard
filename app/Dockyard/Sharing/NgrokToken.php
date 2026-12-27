<?php

namespace App\Dockyard\Sharing;

use App\Dockyard\Exceptions\DockyardException;
use App\Dockyard\Support\JsonFile;
use App\Dockyard\Support\OptionalFile;
use App\Dockyard\Support\Paths;
use RuntimeException;
use SensitiveParameter;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;

/**
 * The authtoken of the user's ngrok account: the one they gave Dockyard,
 * else the one ngrok already has in its own configuration, which is only
 * read.
 */
final class NgrokToken
{
    /**
     * @param  string  $userConfig  ngrok's own configuration file
     */
    public function __construct(
        private readonly Paths $paths,
        private readonly string $userConfig,
    ) {}

    public function read(): ?string
    {
        $token = JsonFile::read($this->paths->ngrokToken())['authtoken'] ?? null;

        return is_string($token) && $token !== '' ? $token : $this->fromNgrok();
    }

    /**
     * Keep the authtoken in a file only the user can read. The whole command
     * ngrok's page offers to copy (`ngrok config add-authtoken …`) is taken
     * too.
     *
     * @throws DockyardException when it does not look like one
     */
    public function save(#[SensitiveParameter] string $token): void
    {
        $words = preg_split('/\s+/', trim($token)) ?: [];
        $token = (string) end($words);

        if (preg_match('/^[A-Za-z0-9_-]{20,}\z/', $token) !== 1) {
            throw new DockyardException('That is not an ngrok authtoken. Copy it from :page.', ['page' => ShareProvider::NGROK_TOKEN_PAGE]);
        }

        JsonFile::write($this->paths->ngrokToken(), ['authtoken' => $token]);
    }

    /**
     * The authtoken `ngrok config add-authtoken` saved: under `agent` since
     * version 3 of its configuration, at the top before.
     */
    private function fromNgrok(): ?string
    {
        try {
            $config = Yaml::parse((string) OptionalFile::read($this->userConfig));
        } catch (ParseException|RuntimeException) {
            return null;
        }

        $token = is_array($config) ? ($config['agent']['authtoken'] ?? $config['authtoken'] ?? null) : null;

        return is_string($token) && $token !== '' ? $token : null;
    }
}
