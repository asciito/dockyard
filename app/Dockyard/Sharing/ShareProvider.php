<?php

namespace App\Dockyard\Sharing;

use App\Dockyard\Support\Message;

/**
 * Who opens the tunnel that shares a project on the internet. Each one is a
 * program of this Mac that Homebrew installs. Cloudflare asks for no account
 * and gives a new address each time; ngrok asks for one and keeps the
 * address of the account.
 */
enum ShareProvider: string
{
    case Cloudflare = 'cloudflare';
    case Ngrok = 'ngrok';

    /** The page of ngrok that shows the authtoken of the account. */
    public const NGROK_TOKEN_PAGE = 'https://dashboard.ngrok.com/get-started/your-authtoken';

    /**
     * Its name, the same in every language.
     */
    public function label(): string
    {
        return match ($this) {
            self::Cloudflare => 'Cloudflare Tunnel',
            self::Ngrok => 'ngrok',
        };
    }

    /**
     * The program that opens the tunnel, which is also its name in Homebrew.
     */
    public function program(): string
    {
        return match ($this) {
            self::Cloudflare => 'cloudflared',
            self::Ngrok => 'ngrok',
        };
    }

    /**
     * Whether it only works with the authtoken of an account.
     */
    public function needsToken(): bool
    {
        return $this === self::Ngrok;
    }

    /**
     * What tells it apart from the others, for choosing one.
     */
    public function description(): Message
    {
        return match ($this) {
            self::Cloudflare => new Message('No account. The address is a new one each time.'),
            self::Ngrok => new Message('With your account. The address can be a fixed one, from its settings.'),
        };
    }
}
