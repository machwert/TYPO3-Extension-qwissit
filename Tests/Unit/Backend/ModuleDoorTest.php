<?php

declare(strict_types=1);

namespace Makewert\Qwissit\Tests\Unit\Backend;

use Makewert\Qwissit\Backend\ModuleController;
use PHPUnit\Framework\TestCase;

/**
 * Every step of the backend module is either one that only shows something (may come as a link) or one that changes
 * something (only as POST of a form with its token). A new step has to be sorted into one of the two lists.
 */
final class ModuleDoorTest extends TestCase
{
    /** @return list<string> the steps handle() knows, read from its switch */
    private static function steps(): array
    {
        $source = (string)file_get_contents(dirname(__DIR__, 3) . '/Classes/Backend/ModuleController.php');
        self::assertSame(1, preg_match('/public function handle\(.*?\n    }\n/s', $source, $handle));
        preg_match_all("/case '([a-z]+)':/", $handle[0], $cases);
        return array_values(array_unique($cases[1]));
    }

    public function testEveryStepIsSortedAsReadingOrWriting(): void
    {
        $steps = self::steps();
        self::assertGreaterThan(20, count($steps));
        foreach ($steps as $step) {
            $writing = isset(ModuleController::WRITING[$step]);
            $reading = in_array($step, ModuleController::READING, true);
            self::assertTrue($writing xor $reading, $step . ' must be in exactly one of WRITING and READING');
        }
        // nothing in the lists that handle() does not know (results is its default)
        self::assertSame([], array_values(array_diff(array_keys(ModuleController::WRITING), $steps)));
        self::assertSame(['results'], array_values(array_diff(ModuleController::READING, $steps)));
    }

    public function testAWritingStepLeadsBackToAnAreaThatOnlyShows(): void
    {
        foreach (ModuleController::WRITING as $step => $area) {
            self::assertContains($area, ['connection', 'person', 'sets'], $step);
            self::assertContains($area, ModuleController::READING, $step);
        }
    }

    public function testWhatDeletesConnectsOrSavesIsWriting(): void
    {
        foreach (['forget', 'connect', 'disconnect', 'display', 'redeem', 'adopt', 'addresses', 'suggest', 'import', 'importsave', 'setcopy', 'setdelete', 'settranslate', 'pagecreate', 'pagetranslate'] as $step) {
            self::assertArrayHasKey($step, ModuleController::WRITING);
        }
    }

    public function testTheGuardStandsBeforeTheSteps(): void
    {
        $source = (string)file_get_contents(dirname(__DIR__, 3) . '/Classes/Backend/ModuleController.php');
        $guard = strpos($source, "isset(self::WRITING[\$action]) && \$request->getMethod() !== 'POST'");
        $switch = strpos($source, 'switch ($action) {');
        $admin = strpos($source, 'in_array($action, $adminOnly, true) && !$admin');
        self::assertNotFalse($guard);
        self::assertNotFalse($switch);
        self::assertNotFalse($admin);
        self::assertLessThan($switch, $guard, 'the guard runs before any step');
        self::assertLessThan($guard, $admin, 'who may not use a step is refused first');
    }
}
