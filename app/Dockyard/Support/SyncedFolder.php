<?php

namespace App\Dockyard\Support;

/**
 * Folders a sync service keeps in step with the cloud. They are local disks
 * to the system, so only their path gives them away, and not every one is
 * caught: those of a service this list does not know, or iCloud's «Desktop &
 * Documents», which keeps the usual paths.
 */
final class SyncedFolder
{
    /** Folders anywhere in a path that a sync service names after itself. */
    private const FOLDERS = ['Dropbox' => 'Dropbox', 'OneDrive' => 'OneDrive', 'Google Drive' => 'Google Drive', 'pCloud Drive' => 'pCloud'];

    /** The providers that macOS lists in ~/Library/CloudStorage, as `<provider>-<account>`. */
    private const PROVIDERS = ['Dropbox' => 'Dropbox', 'OneDrive' => 'OneDrive', 'GoogleDrive' => 'Google Drive', 'Box' => 'Box'];

    /**
     * The sync service that keeps $path in step, or null when none is known
     * to. $userHome is the user's folder.
     */
    public static function serviceFor(string $path, string $userHome): ?string
    {
        $path = rtrim(realpath($path) ?: $path, '/').'/';
        $userHome = rtrim(realpath($userHome) ?: $userHome, '/');

        if (str_starts_with($path, $userHome.'/Library/Mobile Documents/')) {
            return 'iCloud Drive';
        }

        $cloudStorage = $userHome.'/Library/CloudStorage/';

        if (str_starts_with($path, $cloudStorage)) {
            $folder = strtok(substr($path, strlen($cloudStorage)), '/');
            $provider = strtok((string) $folder, '-');

            return self::PROVIDERS[$provider] ?? (string) $folder;
        }

        foreach (explode('/', $path) as $folder) {
            foreach (self::FOLDERS as $name => $service) {
                if ($folder === $name || str_starts_with($folder, $name.' ')) {
                    return $service;
                }
            }
        }

        return null;
    }
}
