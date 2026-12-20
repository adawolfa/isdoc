<?php declare(strict_types=1);

namespace Tests\Adawolfa\ISDOC;

use Adawolfa\ISDOC;
use Adawolfa\ISDOC\Schema\Invoice\DigestMethod;
use Adawolfa\ISDOC\SupplementException;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use ZipArchive;

final class MissingMbstringTest extends TestCase
{

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState(false)]
	public function testSupplementAccessThrows(): void
	{
		require __DIR__ . '/stubs/no-mbstring.php';

		$supplement = new ISDOC\X\Supplement(
			'foo.txt',
			new DigestMethod('http://www.w3.org/2000/09/xmldsig#sha1'),
			'',
			new ZipArchive,
		);

		foreach ([
			fn() => $supplement->getContents(),
			fn() => $supplement->getStream(),
			fn() => $supplement->saveTo(sys_get_temp_dir() . '/isdoc_mbstring'),
			fn() => $supplement->isOk(),
		] as $access) {
			try {
				$access();
				self::fail('Expected the supplement to be inaccessible.');
			} catch (SupplementException $exception) {
				self::assertStringContainsString('"mbstring"', $exception->getMessage());
			}
		}
	}

}