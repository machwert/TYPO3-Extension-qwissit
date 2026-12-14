<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Command;

use Makewert\Qwissit\Api\Client;
use Makewert\Qwissit\Domain\Installation;
use Makewert\Qwissit\Http\Proxy;
use Makewert\Qwissit\Results\Results;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * qwissit:sync-results – hourly in the Scheduler ("Execute console commands") or by cron: results the browser
 * could not save, deletions that wait for Qwissit, kept audio older than 30 days.
 */
final class SyncResultsCommand extends Command
{
    protected function configure(): void
    {
        $this->setDescription('Qwissit: fetch results the browser could not save, send waiting deletions, clean kept audio.');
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
        $output->writeln('Stored: ' . $stored . ', audio removed: ' . $removed);
        return 0;
    }
}
