-- Synthetic fixture only; no real website or personal data.
CREATE TABLE demo_item (
    id INT NOT NULL AUTO_INCREMENT,
    slug VARCHAR(40) NOT NULL,
    title VARCHAR(100) CHARACTER SET utf8mb4 DEFAULT NULL,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE demo_attachment (
    id INT NOT NULL AUTO_INCREMENT,
    item_id INT NOT NULL,
    caption VARCHAR(100) CHARACTER SET utf8mb4 DEFAULT NULL,
    PRIMARY KEY (id),
    KEY item_id (item_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO demo_item (id, slug, title) VALUES
    (1, 'sample-one', '虛構範例 🧪'),
    (7, 'sample-two', NULL);

INSERT INTO demo_attachment (id, item_id, caption) VALUES
    (3, 1, '示例附件'),
    (4, 7, NULL);
