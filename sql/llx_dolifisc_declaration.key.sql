ALTER TABLE llx_dolifisc_declaration ADD UNIQUE INDEX uk_dolifisc_declaration_ref (ref, entity);
ALTER TABLE llx_dolifisc_declaration ADD INDEX idx_dolifisc_declaration_period (entity, form_code, period_start);
