<?php

namespace App\Dockyard\Operations;

use Attribute;

/**
 * Marks a method that can take minutes (Docker pulling and building, a
 * system dialog waiting for the user). The interface never calls one inside
 * a request: it runs the artisan command that does, as an operation
 * (Operations::dispatch()). An architecture test holds Livewire components
 * to it.
 */
#[Attribute(Attribute::TARGET_METHOD)]
final class Slow {}
