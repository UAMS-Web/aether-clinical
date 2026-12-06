<?php

declare(strict_types=1);

use PHPUnit\Framework\ExpectationFailedException;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\ArchViolations\CallsDebugFunction;
use UAMSWeb\Aether\Clinical\Tests\Fixtures\ArchViolations\CallsFilesystemFunction;

/*
|--------------------------------------------------------------------------
| Architecture rules for the add-on's own code
|--------------------------------------------------------------------------
|
| Each rule is paired with a control that runs the SAME forbidden list against
| a known violation under tests/Fixtures/ArchViolations and requires the
| expectation to fail, so a rule that has stopped seeing a violation reads red
| instead of green.
|
| `arch()` is static analysis: a function named only through a string, a
| variable or a dynamic call is not seen. It also sees a namespace only when
| classes under it can be loaded through Composer here, so a rule forbidding the host site's
| `App\` namespace would pass vacuously (measured on #77: a class that
| instantiates an existing `App\` class was not reported) and is not adopted.
|
| The add-on's namespace also holds the tests (`...\Clinical\Tests`), so each
| rule ignores that sub-namespace; the controls target the fixtures directly.
*/

$debugFunctions = ['dd', 'dump', 'var_dump', 'print_r', 'eval', 'exit', 'die'];
$ioFunctions = ['file_get_contents', 'file_put_contents', 'fopen', 'curl_init', 'unlink', 'mkdir', 'rename', 'copy', 'touch', 'scandir', 'glob'];

arch('src leaves no debug or unsafe function call')
    ->expect('UAMSWeb\Aether\Clinical')
    ->not->toUse($debugFunctions)
    ->ignoring('UAMSWeb\Aether\Clinical\Tests');

arch('src makes no direct network or filesystem call')
    ->expect('UAMSWeb\Aether\Clinical')
    ->not->toUse($ioFunctions)
    ->ignoring('UAMSWeb\Aether\Clinical\Tests');

it('fails the debug function rule on a class that calls var_dump', function () use ($debugFunctions): void {
    expect(fn () => expect(CallsDebugFunction::class)->not->toUse($debugFunctions))
        ->toThrow(ExpectationFailedException::class);
});

it('fails the network and filesystem rule on a class that calls file_get_contents', function () use ($ioFunctions): void {
    expect(fn () => expect(CallsFilesystemFunction::class)->not->toUse($ioFunctions))
        ->toThrow(ExpectationFailedException::class);
});
