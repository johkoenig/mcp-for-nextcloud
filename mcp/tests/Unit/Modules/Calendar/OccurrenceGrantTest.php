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

/** Editing one occurrence is an edit like any other: 'occurrence.edit' folds into 'edit' and a stored allow migrates. */
final class OccurrenceGrantTest extends TestCase {
	/** @return void the removed operation is no longer cataloged and folds into edit */
	public function testOccurrenceEditingFoldsIntoEdit(): void {
		self::assertSame(['read', 'create', 'edit', 'move', 'delete', 'transfer', 'availability'], GrantCatalog::CATALOG['calendar']);
		self::assertFalse(GrantPolicy::inCatalog('calendar', 'occurrence.edit'));
		self::assertSame(['edit'], GrantCatalog::migratedOperations('calendar', 'occurrence.edit'));
		$data = new InMemoryConfig();
		$policy = InMemoryConfig::policy($data->mock($this), new InMemoryOAuthStore());
		self::assertFalse($policy->granted('alice', 'calendar', 'edit'));
		self::assertSame([], $data->user);
	}

	/** @return void a stored allow of occurrence.edit reaches members of a group and the user, as edit, nothing more */
	public function testStoredOccurrenceEditGrantMigratesToEdit(): void {
		$data = new InMemoryConfig();
		$data->groupBackends = [new ArrayGroupBackend(static fn (): array => ['team' => ['bob']])];
		$config = $data->mock($this);
		$config->setUserValue('alice', GrantPolicy::APP, 'grant_calendar_occurrence.edit', '1');
		InMemoryConfig::groupPolicy($config, 'team', ['calendar' => ['occurrence.edit']]);
		$policy = InMemoryConfig::policy($config, new InMemoryOAuthStore());
		foreach (['alice', 'bob'] as $uid) {
			self::assertTrue($policy->granted($uid, 'calendar', 'edit'), $uid);
			self::assertFalse($policy->granted($uid, 'calendar', 'create'), $uid);
			self::assertFalse($policy->granted($uid, 'calendar', 'delete'), $uid);
		}
		self::assertFalse($policy->granted('carol', 'calendar', 'edit'));
	}

	/** @return void an individual deny of edit wins over a stored allow of the removed operation */
	public function testIndividualDenyOfEditWinsOverTheMigration(): void {
		$data = new InMemoryConfig();
		$config = $data->mock($this);
		$config->setUserValue('alice', GrantPolicy::APP, 'grant_calendar_occurrence.edit', '1');
		$policy = InMemoryConfig::policy($config, new InMemoryOAuthStore());
		$policy->setGrant('alice', 'calendar', 'edit', false);
		self::assertFalse($policy->granted('alice', 'calendar', 'edit'));
	}
}
