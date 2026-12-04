-- Audit trail: which document line feeds which line of a declaration (factor: chargeable share in the period)

CREATE TABLE llx_dolifisc_declaration_line
(
	rowid				integer AUTO_INCREMENT PRIMARY KEY,
	entity				integer DEFAULT 1 NOT NULL,
	fk_declaration		integer NOT NULL,
	bucket				varchar(16) NOT NULL,				-- line number printed on the form
	source_type			varchar(20) NOT NULL,				-- facture, facture_fourn, expensereport
	fk_source			integer NOT NULL,
	fk_source_line		integer,
	source_ref			varchar(180),
	date_source			date,
	base_ht				double(24,8) DEFAULT 0,
	vat					double(24,8) DEFAULT 0,
	rate				double(7,4) DEFAULT 0,
	factor				double(24,8) DEFAULT 1
) ENGINE=innodb;
