<?php

namespace ElkArte\ScheduledTasks\Tasks;

use ElkArte\Database\QueryInterface;
use tests\ElkArteCommonSetupTest;

class DailyDigestTest extends ElkArteCommonSetupTest
{
	/**
	 * @dataProvider digestAccessCases
	 */
	public function testDigestOmitsContentFromBoardsTheSubscriberCanNoLongerSee(bool $weekly, bool $explicitDeny): void
	{
		global $modSettings, $settings;

		$modSettings['maillist_enabled'] = true;
		$modSettings['maillist_digest_enabled'] = true;
		$modSettings['mail_queue'] = 1;
		$modSettings['mail_type'] = 0;
		$modSettings['deny_boards_access'] = $explicitDeny;
		$settings['theme_dir'] = $settings['default_theme_dir'];

		$blocked = $this->subscriber(21, $explicitDeny ? '4' : '0');
		$allowed = $this->subscriber(22, '4');
		$publicBoard = ['id_board' => '1', 'member_groups' => '0,5', 'deny_member_groups' => ''];
		$privateBoard = ['id_board' => '2', 'member_groups' => '4', 'deny_member_groups' => '6'];

		// Both private subscriptions still exist after the member leaves group 4 or joins a denied group.
		if ($explicitDeny)
		{
			$blocked['additional_groups'] = '6';
		}

		$subscriptions = [
			$blocked + $publicBoard + ['id_topic' => '101'],
			$blocked + $privateBoard + ['id_topic' => '0'],
			$blocked + $privateBoard + ['id_topic' => '102'],
			$allowed + $privateBoard + ['id_topic' => '0'],
		];
		$events = [
			$this->event('reply', 1, 101, 'Public subject', 'Public reply preview'),
			$this->event('topic', 2, 102, 'Private subject', 'Private opening preview'),
			$this->event('reply', 2, 102, 'Private subject', 'Private reply preview'),
		];

		$db = $this->createMock(QueryInterface::class);
		$db->method('fetchQuery')->willReturnCallback(function ($sql, $parameters) use ($subscriptions, $events, $weekly) {
			if (str_contains($sql, 'FROM {db_prefix}log_notify'))
			{
				$this->assertSame($weekly ? '3' : '2', $parameters['notify_regularity']);

				return $this->result($subscriptions);
			}

			return $this->result(str_contains($sql, 'FROM {db_prefix}log_digest') ? $events : []);
		});
		$db->method('query')->willReturnCallback(function ($identifier, $sql) use ($publicBoard, $privateBoard) {
			return $this->result(str_contains($sql, 'FROM {db_prefix}boards') ? [$publicBoard, $privateBoard] : []);
		});

		$messages = [];
		$db->expects($this->once())->method('insert')->willReturnCallback(
			function ($method, $table, $columns, $rows) use (&$messages) {
				$this->assertSame('{db_prefix}mail_queue', $table);
				foreach ($rows as $row)
				{
					$message = array_combine(array_keys($columns), $row);
					$messages[$message['recipient']] = quoted_printable_decode($message['body']);
				}
			}
		);

		$previousDb = $GLOBALS['db_instance'] ?? null;
		$GLOBALS['db_instance'] = $db;
		try
		{
			$task = $weekly ? new WeeklyDigest() : new DailyDigest();
			$this->assertTrue($task->run());
		}
		finally
		{
			$GLOBALS['db_instance'] = $previousDb;
		}

		$this->assertArrayHasKey($blocked['email_address'], $messages);
		$blockedBody = $messages[$blocked['email_address']];
		$this->assertStringContainsString('Public subject', $blockedBody);
		$this->assertStringContainsString('Public reply preview', $blockedBody);
		$this->assertStringNotContainsString('Private subject', $blockedBody);
		$this->assertStringNotContainsString('Private opening preview', $blockedBody);
		$this->assertStringNotContainsString('Private reply preview', $blockedBody);

		$this->assertArrayHasKey($allowed['email_address'], $messages);
		$allowedBody = $messages[$allowed['email_address']];
		$this->assertStringContainsString('Private subject', $allowedBody);
		$this->assertStringContainsString('Private opening preview', $allowedBody);
		$this->assertStringContainsString('Private reply preview', $allowedBody);
	}

	public function digestAccessCases(): array
	{
		return [
			'daily, group removed' => [false, false],
			'weekly, group removed' => [true, false],
			'daily, denied group added' => [false, true],
			'weekly, denied group added' => [true, true],
		];
	}

	private function subscriber(int $id, string $group): array
	{
		return [
			'id_member' => (string) $id,
			'id_group' => $group,
			'id_post_group' => '5',
			'additional_groups' => '',
			'board_moderator' => null,
			'email_address' => 'digest-' . $id . '@example.test',
			'member_name' => 'Digest Member ' . $id,
			'real_name' => '',
			'notify_types' => '1',
			'lngfile' => 'English',
		];
	}

	private function event(string $type, int $board, int $topic, string $subject, string $preview): array
	{
		return [
			'note_type' => $type,
			'last_reply' => $topic * 2,
			'id_topic' => $topic,
			'id_board' => $board,
			'subject' => $subject,
			'body' => $preview,
			'last_body' => $preview,
			'board_name' => 'Board ' . $board,
		];
	}

	private function result(array $rows): object
	{
		return new class($rows) {
			public function __construct(private array $rows)
			{
			}

			public function fetch_assoc()
			{
				return array_shift($this->rows);
			}

			public function fetch_callback($callback): void
			{
				foreach ($this->rows as $row)
				{
					$callback($row);
				}
			}

			public function free_result(): void
			{
			}
		};
	}
}
