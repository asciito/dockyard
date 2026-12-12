<?php

use App\Console\LiveTail;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Helper\Helper;
use Symfony\Component\Console\Output\ConsoleSectionOutput;
use Symfony\Component\Console\Output\OutputInterface;

beforeEach(function () {
    $sections = [];

    // Decorated, as in a terminal: an undecorated section never redraws.
    $this->section = new ConsoleSectionOutput(fopen('php://memory', 'w+'), $sections, OutputInterface::VERBOSITY_NORMAL, true, new OutputFormatter);
});

/**
 * The text the region shows, without its colours.
 */
function shownIn(ConsoleSectionOutput $section): string
{
    return Helper::removeDecoration(new OutputFormatter, $section->getContent());
}

it('shows what is happening and the last lines it received', function () {
    $tail = new LiveTail($this->section, 'Starting shop', 80);

    $tail("one\ntwo\nthree\nfour\n");
    $tail("five\nsix\nsev");

    expect(shownIn($this->section))->toBe("› Starting shop…\n  three\n  four\n  five\n  six\n  sev\n");
});

it('shows a line as a terminal would: redrawn after a carriage return, without colour codes and cut to the width', function () {
    $tail = new LiveTail($this->section, 'Pulling', 20);

    $tail("Downloading 10%\rDownloaded\n\e[32mdone\e[0m\nContainer shop-web-1  Started\n");

    expect(shownIn($this->section))->toBe("› Pulling…\n  Downloaded\n  done\n  Container shop-w…\n");
});

it('folds to the step it did when the step ends', function () {
    $tail = new LiveTail($this->section, 'Stopping shop', 80);
    $tail("Container shop-web-1  Stopped\n");

    $tail->finish();

    expect(shownIn($this->section))->toBe("✓ Stopping shop\n");
});

it('gives back everything it received when the step fails', function () {
    $tail = new LiveTail($this->section, 'Starting shop', 80);
    $tail("one\ntwo\nthree\nfour\nfive\nsix\n");
    $tail('Error response from daemon: port is already allocated');

    expect($tail->fail())->toBe("one\ntwo\nthree\nfour\nfive\nsix\nError response from daemon: port is already allocated\n")
        ->and(shownIn($this->section))->toBe('');
});
