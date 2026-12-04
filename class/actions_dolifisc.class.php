<?php
/*
 * Copyright (C) 2026 DoliFisc
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

require_once DOL_DOCUMENT_ROOT.'/core/class/commonhookactions.class.php';

/**
 * Hooks of the module.
 */
class ActionsDolifisc extends CommonHookActions
{
	/** @var DoliDB */
	public $db;

	/**
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;
	}

	/**
	 * Access to the documents of the module through document.php: the VAT declarations are never given to
	 * external users, require the read permission, and only those of the entity in use are served (the
	 * entity asked in the URL comes from the user).
	 *
	 * @param array<string,mixed> $parameters  Parameters of the hook
	 * @param object              $object      Object
	 * @param string              $action      Action
	 * @param HookManager         $hookmanager Hook manager
	 * @return int 0: nothing to do, 1: replaces the standard check
	 */
	public function checkSecureAccess($parameters, &$object, &$action, $hookmanager)
	{
		global $conf;

		if (($parameters['modulepart'] ?? '') !== 'dolifisc') {
			return 0;
		}
		$user = $parameters['fuser'];
		// document.php loads the entity of the URL: compare with the one of the session
		$entity = isset($_SESSION['dol_entity']) ? (int) $_SESSION['dol_entity'] : (int) $conf->entity;
		$allowed = empty($user->socid) && $user->hasRight('dolifisc', 'lire') && (int) ($parameters['entity'] ?? 0) === $entity;
		$this->results = array('accessallowed' => $allowed ? 1 : 0);
		return 1;
	}
}
