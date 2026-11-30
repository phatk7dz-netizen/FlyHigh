USE flyhigh;

INSERT INTO roles (name)
SELECT seed.name FROM (
    SELECT 'customer' AS name UNION ALL SELECT 'staff' UNION ALL SELECT 'admin'
) seed
WHERE NOT EXISTS (SELECT 1 FROM roles r WHERE r.name = seed.name);
