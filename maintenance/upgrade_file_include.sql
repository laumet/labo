-- same upgrade as upgrade_file_include.php, for page_with_modules (safe to run again)
ALTER TABLE generator ADD COLUMN IF NOT EXISTS file_include VARCHAR(255) NULL DEFAULT NULL AFTER table_name;

INSERT INTO generator (text_id, can_not_be_deleted, title, table_name, file_include, user_type, page, form, section, position_in_section, display, conditional_display)
SELECT '', 1, 'Plugins', '', 'plugins', 'sa', 'labo', '', 1, 3, '{}', 'null' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM generator WHERE file_include = 'plugins');

INSERT IGNORE INTO page_modules (page_id, generator_id, position)
SELECT p.id, g.id, 99 FROM pages p, generator g WHERE p.slug = 'administration' AND g.file_include = 'plugins';

INSERT IGNORE INTO module_permissions (role_id, generator_id, can_view, can_edit, can_add, can_delete)
SELECT r.id, g.id, 1, 1, 1, 1 FROM roles r, generator g WHERE r.role_short_name = 'sa' AND g.file_include = 'plugins';

UPDATE generator SET display = JSON_SET(display, '$."99"', JSON_OBJECT('column_name', 'file_include', 'label', 'file (module without table)', 'input', JSON_OBJECT('type', 'text')))
WHERE table_name = 'generator' AND JSON_VALID(display) AND display NOT LIKE '%file_include%';

-- check: one line with a page and can_view = 1
SELECT g.id, g.title, p.title AS page, mp.can_view FROM generator g
LEFT JOIN page_modules pm ON pm.generator_id = g.id LEFT JOIN pages p ON p.id = pm.page_id
LEFT JOIN module_permissions mp ON mp.generator_id = g.id WHERE g.file_include = 'plugins';
