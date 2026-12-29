-- Synthetic checks; all three databases must be on the isolated test server.
DELIMITER //
CREATE PROCEDURE demo_upgrade_check()
BEGIN
    IF (SELECT COUNT(*) FROM legacy_before.demo_item) <> (SELECT COUNT(*) FROM legacy_copy.demo_item)
       OR EXISTS (
           SELECT 1 FROM legacy_before.demo_item b
           LEFT JOIN legacy_copy.demo_item a ON a.id = b.id
           WHERE a.id IS NULL OR NOT (a.slug <=> b.slug) OR NOT (a.title <=> b.title)
              OR a.sorter <> 0
       ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Synthetic item data changed';
    END IF;

    IF (SELECT COUNT(*) FROM legacy_before.demo_attachment) <> (SELECT COUNT(*) FROM legacy_copy.demo_attachment)
       OR EXISTS (
           SELECT 1 FROM legacy_before.demo_attachment b
           LEFT JOIN legacy_copy.demo_attachment a ON a.id = b.id
           LEFT JOIN legacy_copy.demo_item i ON i.id = a.item_id
           WHERE a.id IS NULL OR NOT (a.item_id <=> b.item_id)
              OR NOT (a.caption <=> b.caption) OR i.id IS NULL
       ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Synthetic attachment or relationship changed';
    END IF;

    IF (SELECT COUNT(*) FROM legacy_copy.demo_item_lang) <> (SELECT COUNT(*) FROM legacy_copy.demo_item)
       OR EXISTS (
           SELECT 1 FROM legacy_copy.demo_item i
           LEFT JOIN legacy_copy.demo_item_lang l ON l.parent_id = i.id AND l.lang = 'tw'
           WHERE l.id IS NULL OR NOT (l.title <=> i.title)
       ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Synthetic language rows do not match';
    END IF;

    IF (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = 'legacy_copy')
       <> (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = 'target_reference')
       OR EXISTS (
           SELECT 1 FROM information_schema.columns t
           LEFT JOIN information_schema.columns a
             ON a.table_schema = 'legacy_copy' AND a.table_name = t.table_name AND a.column_name = t.column_name
           WHERE t.table_schema = 'target_reference'
             AND (a.column_name IS NULL OR NOT (a.column_type <=> t.column_type)
                  OR NOT (a.is_nullable <=> t.is_nullable) OR NOT (a.column_default <=> t.column_default)
                  OR NOT (a.character_set_name <=> t.character_set_name)
                  OR NOT (a.collation_name <=> t.collation_name) OR NOT (a.extra <=> t.extra))
       ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Synthetic schema columns do not match';
    END IF;

    IF (SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = 'legacy_copy')
       <> (SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = 'target_reference')
       OR EXISTS (
           SELECT 1 FROM information_schema.statistics t
           LEFT JOIN information_schema.statistics a
             ON a.table_schema = 'legacy_copy' AND a.table_name = t.table_name
            AND a.index_name = t.index_name AND a.seq_in_index = t.seq_in_index
           WHERE t.table_schema = 'target_reference'
             AND (a.index_name IS NULL OR NOT (a.non_unique <=> t.non_unique)
                  OR NOT (a.column_name <=> t.column_name) OR NOT (a.sub_part <=> t.sub_part)
                  OR NOT (a.index_type <=> t.index_type))
       ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Synthetic schema indexes do not match';
    END IF;
END//
DELIMITER ;

CALL demo_upgrade_check();
DROP PROCEDURE demo_upgrade_check;
