<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Tests\Unit\Modules\Calendar;

use OCA\Mcp\Access\Grants\GrantCatalog;
use OCA\Mcp\Access\Grants\GrantPolicy;
use OCA\Mcp\Tests\Unit\ArrayGroupBackend;
use OCA\Mcp\Tests\Unit\InMemoryConfig;
use OCA\Mcp\Tests\Unit\OAuth\Storage\InMemoryOAuthStore;
use PHPUnit\Framework\TestCase;

/** Cancelling one occurrence is a delete on it: 'occurrence.delete' folds into 'delete' and a stored allow migrates. */
final class OccurrenceCancelGrantTest extends TestCase {
	/** @return void the removed operation is no longer cataloged and folds into delete */
	public function testOccurrenceCancellationFoldsIntoDelete(): void {
		self::assertSame(['read', 'create', 'edit', 'move', 'delete', 'transfer', 'availability'], GrantCatalog::CATALOG['calendar']);
		self::assertFalse(GrantPolicy::inCatalog('calendar', 'occurrence.delete'));
		self::assertSame(['delete'], GrantCatalog::migratedOperations('calendar', 'occurrence.delete'));
		$data = new InMemoryConfig();
		$policy = InMemoryConfig::policy($data->mock($this), new InMemoryOAuthStore());
		self::assertFalse($policy->granted('alice', 'calendar', 'delete'));
		self::assertSame([], $data->user);
	}

	/** @return void a stored allow of occurrence.delete reaches the user and group members as delete, nothing more */
	public function testStoredOccurrenceDeleteGrantMigratesToDelete(): void {
		$data = new InMemoryConfig();
		$data->groupBackends = [new ArrayGroupBackend(static fn (): array => ['team' => ['bob']])];
		$config = $data->mock($this);
		$config->setUserValue('alice', GrantPolicy::APP, 'grant_calendar_occurrence.delete', '1');
		InMemoryConfig::groupPolicy($config, 'team', ['calendar' => ['occurrence.delete']]);
		$policy = InMemoryConfig::policy($config, new InMemoryOAuthStore());
		foreach (['alice', 'bob'] as $uid) {
			self::assertTrue($policy->granted($uid, 'calendar', 'delete'), $uid);
			self::assertFalse($policy->granted($uid, 'calendar', 'edit'), $uid);
		}
		self::assertFalse($policy->granted('carol', 'calendar', 'delete'));
	}
}
