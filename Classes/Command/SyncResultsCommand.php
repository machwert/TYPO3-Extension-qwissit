<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Command;

use Makewert\Qwissit\Api\Client;
use Makewert\Qwissit\Domain\Installation;
use Makewert\Qwissit\Http\Proxy;
use Makewert\Qwissit\Local\Engine;
use Makewert\Qwissit\Results\Results;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * qwissit:sync-results – hourly in the Scheduler ("Execute console commands") or by cron: results the browser
 * could not save, deletions that wait for Qwissit, kept audio older than 30 days; exams of own sets whose time ran
 * out are scored, unfinished rounds of own sets older than 30 days removed.
 */
final class SyncResultsCommand extends Command
{
    protected function configure(): void
    {
        $this->setDescription('Qwissit: fetch results the browser could not save, score exams of own sets whose time ran out, send waiting deletions, clean kept audio.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $stored = 0;
        foreach (Installation::all() as $installation) {
            $count = Results::sync(new Client($installation));
            $stored += $count;
            if ($installation->isConnected()) {
                $output->writeln($installation->siteIdentifier() . ': ' . $count . ' result(s) stored');
            }
        }
        $removed = Proxy::cleanAudio();
        $expired = Engine::expire();
        $cleaned = Engine::clean();
        $output->writeln('Stored: ' . $stored . ', audio removed: ' . $removed . ', own sets: ' . $expired . ' exam(s) scored, ' . $cleaned . ' old round(s) removed');
        return 0;
    }
}
