<?php

/*
 * Dockyard stores nothing through Laravel's filesystem. This file only exists
 * to stop the framework default from serving storage/app/private over HTTP
 * (the `serve` option registers GET and PUT routes under /storage).
 */
return [

    'default' => 'local',

    'disks' => [
        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'serve' => false,
            'throw' => false,
        ],
    ],

];
