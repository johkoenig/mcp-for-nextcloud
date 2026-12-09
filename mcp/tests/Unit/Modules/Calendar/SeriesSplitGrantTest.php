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

/** Splitting a series is an edit that creates: 'series.split' folds into 'edit' and needs create besides it. */
final class SeriesSplitGrantTest extends TestCase {
	/** @return void the removed operation is no longer cataloged and folds into edit */
	public function testSeriesSplitFoldsIntoEdit(): void {
		self::assertSame(['read', 'create', 'edit', 'move', 'delete', 'transfer', 'availability'], GrantCatalog::CATALOG['calendar']);
		self::assertFalse(GrantPolicy::inCatalog('calendar', 'series.split'));
		self::assertSame(['edit'], GrantCatalog::migratedOperations('calendar', 'series.split'));
		$data = new InMemoryConfig();
		$policy = InMemoryConfig::policy($data->mock($this), new InMemoryOAuthStore());
		self::assertFalse($policy->granted('alice', 'calendar', 'edit'));
		self::assertSame([], $data->user);
	}

	/** @return void a stored allow of series.split reaches the user and group members as edit, nothing more */
	public function testStoredSeriesSplitGrantMigratesToEdit(): void {
		$data = new InMemoryConfig();
		$data->groupBackends = [new ArrayGroupBackend(static fn (): array => ['team' => ['bob']])];
		$config = $data->mock($this);
		$config->setUserValue('alice', GrantPolicy::APP, 'grant_calendar_series.split', '1');
		InMemoryConfig::groupPolicy($config, 'team', ['calendar' => ['series.split']]);
		$policy = InMemoryConfig::policy($config, new InMemoryOAuthStore());
		foreach (['alice', 'bob'] as $uid) {
			self::assertTrue($policy->granted($uid, 'calendar', 'edit'), $uid);
			self::assertFalse($policy->granted($uid, 'calendar', 'create'), $uid);
			self::assertFalse($policy->granted($uid, 'calendar', 'delete'), $uid);
		}
		self::assertFalse($policy->granted('carol', 'calendar', 'edit'));
	}
}
