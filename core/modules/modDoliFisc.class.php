<?php
/*
 * Copyright (C) 2026 DoliFisc
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

include_once DOL_DOCUMENT_ROOT.'/core/modules/DolibarrModules.class.php';

/**
 * Descriptor of the DoliFisc module.
 */
class modDoliFisc extends DolibarrModules
{
	/**
	 * @param DoliDB $db Database handler
	 */
	public function __construct($db)
	{
		$this->db = $db;
		$this->numero = 512600;
		$this->rights_class = 'dolifisc';
		$this->family = 'financial';
		$this->module_position = '90';
		$this->name = preg_replace('/^mod/i', '', get_class($this));
		$this->description = 'ModuleDoliFiscDesc';
		$this->descriptionlong = 'ModuleDoliFiscDescLong';
		$this->editor_name = 'DoliFisc';
		$this->version = '1.0.0';
		$this->const_name = 'MAIN_MODULE_'.strtoupper($this->name);
		$this->picto = 'fa-file-invoice';

		$this->module_parts = array(
			// Refuses the documents of the module to external users on document.php
			'hooks' => array('data' => array('document'), 'entity' => '0')
		);

		$this->dirs = array('/dolifisc/temp');
		$this->config_page_url = array('setup.php@dolifisc');

		$this->hidden = false;
		$this->depends = array('modSociete', 'modFacture');
		$this->requiredby = array();
		$this->conflictwith = array();
		$this->langfiles = array('dolifisc@dolifisc');
		$this->phpmin = array(8, 2);
		$this->need_dolibarr_version = array(24, -3);
		$this->warnings_activation = array();
		$this->warnings_activation_ext = array();

		$this->const = array();
		$this->tabs = array();
		$this->dictionaries = array();
		$this->boxes = array();
		$this->cronjobs = array();

		$this->rights = array();
		$r = 0;
		foreach (array('lire' => 'DoliFiscRightRead', 'creer' => 'DoliFiscRightWrite', 'valider' => 'DoliFiscRightValidate', 'supprimer' => 'DoliFiscRightDelete') as $action => $label) {
			$this->rights[$r][0] = (int) ($this->numero.sprintf('%02d', $r + 1));
			$this->rights[$r][1] = $label;
			$this->rights[$r][4] = $action;
			$r++;
		}

		$this->menu = array();
		$common = array(
			'type' => 'left',
			'mainmenu' => 'billing',
			'langs' => 'dolifisc@dolifisc',
			'enabled' => 'isModEnabled("dolifisc")',
			'target' => '',
			'user' => 0
		);
		$this->menu[] = $common + array(
			'fk_menu' => 'fk_mainmenu=billing',
			'titre' => 'DoliFiscMenu',
			'prefix' => img_picto('', $this->picto, 'class="pictofixedwidth"'),
			'leftmenu' => 'dolifisc',
			'url' => '/dolifisc/index.php?mainmenu=billing&leftmenu=dolifisc',
			'position' => 1000,
			'perms' => '$user->hasRight("dolifisc", "lire")'
		);
		$this->menu[] = $common + array(
			'fk_menu' => 'fk_mainmenu=billing,fk_leftmenu=dolifisc',
			'titre' => 'DoliFiscMenuNew',
			'leftmenu' => 'dolifisc_new',
			'url' => '/dolifisc/card.php?mainmenu=billing&leftmenu=dolifisc&action=create',
			'position' => 1001,
			'perms' => '$user->hasRight("dolifisc", "creer")'
		);
	}

	/**
	 * Activation: creates the tables.
	 *
	 * @param string $options Options
	 * @return int 1 if OK, 0 if refused
	 */
	public function init($options = '')
	{
		global $mysoc, $langs;

		$country = is_object($mysoc) ? (string) $mysoc->country_code : '';
		if ($country === '') {
			// $mysoc is not reloaded when the company is set up and the module activated by the same script.
			// Format of the constant: "id:code:label"
			$parts = explode(':', getDolGlobalString('MAIN_INFO_SOCIETE_COUNTRY'));
			$country = $parts[1] ?? '';
		}
		if (!in_array($country, array('FR', 'GP', 'MQ', 'RE', 'GF', 'YT'), true)) {
			$langs->load('dolifisc@dolifisc');
			$this->error = $langs->trans('DoliFiscErrorCountry');
			$this->errors[] = $this->error;
			return 0;
		}

		$result = $this->_load_tables('/dolifisc/sql/');
		if (!$result) {
			return -1;
		}

		$this->remove($options);

		return $this->_init(array(), $options);
	}

	/**
	 * Deactivation: the data is kept.
	 *
	 * @param string $options Options
	 * @return int
	 */
	public function remove($options = '')
	{
		return $this->_remove(array(), $options);
	}
}
