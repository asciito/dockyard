<?php

use App\Dockyard\Support\SyncedFolder;

test('a folder a sync service keeps in step is told by its path', function (string $path, ?string $service) {
    expect(SyncedFolder::serviceFor($path, '/Users/jane'))->toBe($service);
})->with([
    'icloud drive' => ['/Users/jane/Library/Mobile Documents/com~apple~CloudDocs/dockyard', 'iCloud Drive'],
    'google drive' => ['/Users/jane/Library/CloudStorage/GoogleDrive-jane@example.com/My Drive/dockyard', 'Google Drive'],
    'an unknown provider' => ['/Users/jane/Library/CloudStorage/Acme-jane/dockyard', 'Acme-jane'],
    'dropbox' => ['/Users/jane/Dropbox/dockyard', 'Dropbox'],
    'a named dropbox' => ['/Users/jane/Dropbox (Personal)/dockyard', 'Dropbox'],
    'onedrive of a company' => ['/home/jane/OneDrive - Contoso/dockyard', 'OneDrive'],
    'the default home' => ['/Users/jane/.dockyard', null],
    'a folder that only starts like one' => ['/Users/jane/Dropboxes/dockyard', null],
]);
