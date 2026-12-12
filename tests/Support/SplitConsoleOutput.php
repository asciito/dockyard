<?php

namespace Tests\Support;

use LogicException;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\ConsoleSectionOutput;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * A console output that keeps what goes to stdout and what goes to stderr
 * apart, as a terminal does, so a test can tell which one a command wrote
 * to. Pass it to Artisan::call(); fetch() reads stdout, errors() stderr.
 */
final class SplitConsoleOutput extends BufferedOutput implements ConsoleOutputInterface
{
    private OutputInterface $stderr;

    public function __construct()
    {
        parent::__construct();

        $this->stderr = new BufferedOutput;
    }

    public function getErrorOutput(): OutputInterface
    {
        return $this->stderr;
    }

    public function setErrorOutput(OutputInterface $error): void
    {
        $this->stderr = $error;
    }

    public function section(): ConsoleSectionOutput
    {
        throw new LogicException('A split output has no sections.');
    }

    /**
     * What the command wrote to stderr.
     */
    public function errors(): string
    {
        return $this->stderr instanceof BufferedOutput ? $this->stderr->fetch() : '';
    }
}
