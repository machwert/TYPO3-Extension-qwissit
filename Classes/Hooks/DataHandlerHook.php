<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Hooks;

use Makewert\Qwissit\Service\Privacy;
use TYPO3\CMS\Core\DataHandling\DataHandler;

/** A frontend user is deleted: the results here and the data at Qwissit go as well. */
final class DataHandlerHook
{
    public function processCmdmap_deleteAction(string $table, $id, array $record, &$recordWasDeleted, DataHandler $dataHandler): void
    {
        if ($table === 'fe_users' && (int)$id > 0) {
            Privacy::forgetUser((int)$id);
        }
    }
}
