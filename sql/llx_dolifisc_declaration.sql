-- Declarations prepared by DoliFisc

CREATE TABLE llx_dolifisc_declaration
(
	rowid				integer AUTO_INCREMENT PRIMARY KEY,
	entity				integer DEFAULT 1 NOT NULL,
	ref					varchar(64) NOT NULL,
	form_code			varchar(16) NOT NULL,
	period_start		date NOT NULL,
	period_end			date NOT NULL,
	status				smallint DEFAULT 0 NOT NULL,		-- 0 draft, 1 validated, 2 filed
	computed			mediumtext,							-- JSON: result of the calculation
	manual				mediumtext,							-- JSON: manual entries, field => value
	amount_due			double(24,8) DEFAULT 0,
	credit_amount		double(24,8) DEFAULT 0,
	note				text,
	date_creation		datetime NOT NULL,
	tms					timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
	fk_user_creat		integer NOT NULL,
	fk_user_modif		integer,
	date_validation		datetime,
	fk_user_valid		integer,
	date_filed			date
) ENGINE=innodb;
