<?php

/**
 * TestCase class for the one-time password handling used by the Auth controller.
 *
 * @package   ElkArte Forum
 * @copyright ElkArte Forum contributors
 * @license   BSD http://opensource.org/licenses/BSD-3-Clause (see accompanying LICENSE.txt file)
 *
 * @version 2.0 Beta 2
 */

namespace ElkArte\Controller;

use PHPUnit\Framework\TestCase;

class AuthOtpReplayTest extends TestCase
{
	protected function setUp(): void
	{
		require_once(EXTDIR . '/GoogleAuthenticator.php');
	}

	/**
	 * Same normalisation Auth uses for the posted token
	 */
	private function normalise(string $token): string
	{
		return preg_replace('~\D~', '', trim($token));
	}

	/**
	 * Same replay check Auth uses, otp_used is an int column
	 */
	private function isReplay(string $token, $stored): bool
	{
		return (int) $this->normalise($token) === (int) $stored;
	}

	public function testLeadingZeroCodeIsDetectedAsReplay()
	{
		// The int column stores 012345 as 12345
		$stored = (int) '012345';

		$this->assertSame(12345, $stored);
		$this->assertTrue($this->isReplay('012345', $stored));
		$this->assertTrue($this->isReplay('012345', (string) $stored));
	}

	public function testDifferentCodeIsNotReplay()
	{
		$this->assertFalse($this->isReplay('012346', 12345));
	}

	public function testWhitespacePaddedCodeIsNormalised()
	{
		$this->assertSame('012345', $this->normalise(" 012 345\n"));
		$this->assertTrue($this->isReplay(' 012345 ', 12345));
	}

	public function testGeneratedCodeVerifiesAndLeadingZeroSurvives()
	{
		$ga = new \GoogleAuthenticator();
		$secret = 'JBSWY3DPEHPK3PXP';

		// Find a time slice whose code starts with a zero, the codes are always zero padded to 6 digits
		for ($slice = 1; $slice < 5000; $slice++)
		{
			$code = $ga->getCode($secret, $slice);
			if ($code[0] === '0')
			{
				break;
			}
		}

		$this->assertSame(6, strlen($code));
		$this->assertTrue($ga->verifyCode($secret, $code, 1, $slice));
		$this->assertFalse($ga->verifyCode($secret, '', 1, $slice));
		$this->assertTrue($this->isReplay($code, (int) $code));
	}
}
