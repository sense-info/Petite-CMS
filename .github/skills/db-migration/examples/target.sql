-- Synthetic reference schema only; not the F3CMS production schema.
CREATE TABLE demo_item (
    id INT NOT NULL AUTO_INCREMENT,
    slug VARCHAR(40) NOT NULL,
    title VARCHAR(100) CHARACTER SET utf8mb4 DEFAULT NULL,
    sorter INT NOT NULL DEFAULT 0,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE demo_attachment (
    id INT NOT NULL AUTO_INCREMENT,
    item_id INT NOT NULL,
    caption VARCHAR(100) CHARACTER SET utf8mb4 DEFAULT NULL,
    PRIMARY KEY (id),
    KEY item_id (item_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE demo_item_lang (
    id INT NOT NULL AUTO_INCREMENT,
    lang VARCHAR(5) NOT NULL DEFAULT 'tw',
    parent_id INT NOT NULL,
    title VARCHAR(100) CHARACTER SET utf8mb4 DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY lang_parent (lang, parent_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
