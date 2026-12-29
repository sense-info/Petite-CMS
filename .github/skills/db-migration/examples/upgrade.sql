-- Synthetic example only; do not run against a real website.
SET NAMES utf8mb4;
SET SESSION sql_mode = 'STRICT_ALL_TABLES,NO_ENGINE_SUBSTITUTION,NO_AUTO_VALUE_ON_ZERO';

DELIMITER //
CREATE PROCEDURE demo_upgrade_preflight()
BEGIN
    IF DATABASE() IS NULL OR DATABASE() <> 'legacy_copy' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Select the synthetic legacy_copy database';
    END IF;
    IF (SELECT COUNT(*) FROM information_schema.tables
        WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE'
          AND table_name IN ('demo_item', 'demo_attachment')) <> 2 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Synthetic source tables are missing';
    END IF;
    IF EXISTS (SELECT 1 FROM information_schema.tables
               WHERE table_schema = DATABASE() AND table_name = 'demo_item_lang')
       OR EXISTS (SELECT 1 FROM information_schema.columns
                  WHERE table_schema = DATABASE() AND table_name = 'demo_item' AND column_name = 'sorter') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Synthetic upgrade already applied or partially applied';
    END IF;
    IF (SELECT COUNT(*) FROM information_schema.columns
        WHERE table_schema = DATABASE() AND table_name = 'demo_item'
          AND column_name IN ('id', 'slug', 'title')) <> 3 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Synthetic source columns are missing';
    END IF;
END//
DELIMITER ;

CALL demo_upgrade_preflight();
DROP PROCEDURE demo_upgrade_preflight;

ALTER TABLE demo_item ADD sorter INT NOT NULL DEFAULT 0;
CREATE TABLE demo_item_lang (
    id INT NOT NULL AUTO_INCREMENT,
    lang VARCHAR(5) NOT NULL DEFAULT 'tw',
    parent_id INT NOT NULL,
    title VARCHAR(100) CHARACTER SET utf8mb4 DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY lang_parent (lang, parent_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- This language decision is specific to the synthetic example.
INSERT INTO demo_item_lang (lang, parent_id, title)
SELECT 'tw', id, title FROM demo_item;
