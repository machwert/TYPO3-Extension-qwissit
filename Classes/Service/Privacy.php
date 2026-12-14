<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Service;

use Makewert\Qwissit\Api\ApiError;
use Makewert\Qwissit\Api\Client;
use Makewert\Qwissit\Domain\Installation;
use Makewert\Qwissit\Local\Engine;
use Makewert\Qwissit\Results\Results;

/**
 * Deleting a person: when a frontend user is deleted (DataHandler hook) or an administrator deletes the data of a
 * user in the backend module, the results on this site and the data at Qwissit are removed. If Qwissit cannot be
 * reached, the pseudonym waits in a queue of the installation and is sent again with the hourly catch-up.
 */
final class Privacy
{
    /**
     * Forget a frontend user on every site of this instance.
     *
     * @return array{0:bool,1:bool} something removed here, something still open at Qwissit
     */
    public static function forgetUser(int $userId): array
    {
        $removed = false;
        $open = false;
        foreach (Installation::all() as $installation) {
            $client = new Client($installation);
            $learner = $client->learnerUser($userId);
            $removed = Results::deleteLearner($installation->uid(), $learner) > 0 || $removed;
            $removed = Engine::forgetLearner($installation->uid(), $learner) > 0 || $removed;
            if ($installation->isConnected() && !self::deleteRemote($client, $learner)) {
                $queue = (array)$installation->setting('delete_queue', []);
                $queue[$learner] = time();
                $installation->setSettings(['delete_queue' => $queue]);
                $open = true;
            }
        }
        return [$removed, $open];
    }

    public static function deleteRemote(Client $client, string $learner): bool
    {
        try {
            $client->request('POST', '/lms/v1/learner/delete', ['learner' => $learner]);
            return true;
        } catch (ApiError $e) {
            return false;
        }
    }

    /** Send the waiting deletions again. */
    public static function retry(Client $client): void
    {
        $installation = $client->installation();
        $queue = (array)$installation->setting('delete_queue', []);
        if ($queue === []) {
            return;
        }
        foreach (array_keys($queue) as $learner) {
            if (self::deleteRemote($client, (string)$learner)) {
                unset($queue[$learner]);
            }
        }
        $installation->setSettings(['delete_queue' => $queue]);
    }
}
