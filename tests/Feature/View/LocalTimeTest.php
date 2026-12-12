<?php

use App\View\LocalTime;
use Illuminate\Support\Carbon;

test('times are shown in the time zone of the computer', function () {
    $this->host->shouldReceive('timezone')->andReturn('America/Mexico_City');
    $utc = Carbon::parse('2026-12-05 03:30:15', 'UTC');

    expect(app(LocalTime::class)->time($utc))->toBe('21:30:15')
        ->and(app(LocalTime::class)->date($utc))->toBe('4 dic. 2026');
});

test('dates follow the language of the interface', function () {
    app()->setLocale('en');

    expect(app(LocalTime::class)->date(Carbon::parse('2026-12-04 10:42', 'UTC')))->toBe('Dec 4, 2026');
});
