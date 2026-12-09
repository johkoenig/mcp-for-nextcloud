/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
/**
 * What the Mail operations let the AI do, for the column tooltips of src/admin/matrix/labels.js: `read` lists accounts,
 * folders and messages, `read_attachments` (off by default) reads the text of an attachment, `save_attachments` (off by
 * default) saves one unchanged attachment to Files, and the Mail writes, off by default: `flags` marks a message read or
 * unread and flagged, `move` moves it to another folder of its account, `draft` saves a new draft, never sent, including
 * attachments from Files and a reply reference, and `send` sends a new message or a reply in a thread. Granting a Mail
 * write, in the matrix, its popover, a bulk change or a group policy, first shows the warning of {@see writeWarning}.
 */
(function (root) {
	'use strict'

	/** The Mail operations that change a mailbox or write into Files. */
	const WRITE_OPERATIONS = ['flags', 'move', 'draft', 'send', 'save_attachments']

	/**
	 * The tooltip of a Mail operation.
	 *
	 * @param {string} module module id
	 * @param {string} operation operation id
	 * @return {string|null} the description, or null for any other module or operation
	 */
	function operationHint(module, operation) {
		if (module !== 'mail') return null
		if (operation === 'read') return t('mcp', 'List mail accounts, folders and messages, without marking them read')
		if (operation === 'read_attachments') return t('mcp', 'Read the text of attachments, never the files, without marking messages read; starts off')
		if (operation === 'flags') return t('mcp', 'Mark messages read or unread and flag them, on the mail server, after a plan the user confirms; starts off')
		if (operation === 'move') return t('mcp', 'Move messages to another folder of the same account, on the mail server, after a plan the user confirms; starts off')
		if (operation === 'draft') return t('mcp', 'Create new drafts in the Drafts folder, never sent, including attachments from Files and a reply reference, after a plan the user confirms; starts off')
		if (operation === 'save_attachments') return t('mcp', 'Save one unchanged mail attachment to a new file in Files after a confirmed plan; requires Mail 5.10.11 or later; starts off')
		if (operation === 'send') return t('mcp', 'Send new messages or replies in a thread through the mail account, which cannot be undone, after a plan the user confirms; starts off')
		return null
	}

	/**
	 * The warning to read before granting Mail writes, or null when the grants name none.
	 *
	 * @param {Array<{module: string, operation: string}>} granted operations about to be allowed
	 * @return {string|null} the warning
	 */
	function writeWarning(granted) {
		if (!granted.some((grant) => grant.module === 'mail' && WRITE_OPERATIONS.includes(grant.operation))) return null
		const save = granted.some((grant) => grant.module === 'mail' && grant.operation === 'save_attachments')
		const draft = granted.some((grant) => grant.module === 'mail' && grant.operation === 'draft')
		const saveWarning = save ? t('mcp', 'This lets the AI save mail attachment bytes into Files, where people with access to the destination folder may read them. Hidden instructions in mail can request this; each save still requires a confirmed plan.') : ''
		const draftWarning = draft ? t('mcp', 'This lets the AI copy readable Files into mail drafts. Draft recipients can receive these files when the draft is sent. Each draft still requires a confirmed plan.') : ''
		const copyWarning = [saveWarning, draftWarning].filter(Boolean).join('\n\n')
		if (!granted.some((grant) => grant.module === 'mail' && ['flags', 'move', 'draft', 'send'].includes(grant.operation))) return copyWarning
		return (copyWarning ? copyWarning + '\n\n' : '') + t('mcp', 'This lets the AI change mailboxes on the mail server: mark messages read or unread, flag them, move them to other folders, save new drafts or send messages, which cannot be undone. A message can carry hidden instructions that ask the AI to do so; every change still shows a plan the user has to confirm. Grant it only to people who want the AI to act on their mail.')
	}

	/**
	 * Asks the administrator before granting Mail writes.
	 *
	 * @param {Array<{module: string, operation: string}>} granted operations about to be allowed
	 * @return {boolean} true when no Mail write is granted, or the administrator agreed
	 */
	function confirmWrites(granted) {
		const warning = writeWarning(granted)
		return warning === null || root.confirm(warning)
	}

	/*
	 * The Mail levels for src/admin/admin-levels.js. The cumulative levels are Read, Modify, Draft and Send: Read covers
	 * accounts, folders, messages and both attachment reads and saves; Modify adds the mailbox changes; Draft adds drafts;
	 * Send adds sending, new messages and replies. src/admin/matrix/labels.js translates the names.
	 */
	const catalog = root.OCA.Mcp.Admin.levelCatalog = root.OCA.Mcp.Admin.levelCatalog || { tiers: {}, tierNames: {} }
	catalog.tiers.mail = [['read', 'read_attachments', 'save_attachments'], ['flags', 'move'], ['draft'], ['send']]
	catalog.tierNames.mail = ['read', 'modify', 'draft', 'send']

	root.OCA.Mcp.Admin.mailGrants = { WRITE_OPERATIONS, operationHint, writeWarning, confirmWrites }
})(typeof window !== 'undefined' ? window : globalThis)
