-- Add a five-photo set to each tour. Re-running this seed is safe.
SET NAMES utf8mb4;
START TRANSACTION;

INSERT INTO tour_images (tour_id, image_url, is_primary)
SELECT t.id, images.image_url, 0
FROM tours AS t
JOIN destinations AS d ON d.id = t.destination_id
JOIN (
    SELECT 1 AS destination_id, 'https://images.unsplash.com/photo-1528127269322-539801943592?w=1200' AS image_url
    UNION ALL SELECT 1, 'https://images.unsplash.com/photo-1501785888041-af3ef285b470?w=1200'
    UNION ALL SELECT 1, 'https://images.unsplash.com/photo-1675111066042-9baa4c343157?w=1200'
    UNION ALL SELECT 1, 'https://images.unsplash.com/photo-1561461221-959c3f16234b?w=1200'
    UNION ALL SELECT 1, 'https://images.unsplash.com/photo-1707292098544-755fa220732b?w=1200'
    UNION ALL SELECT 2, 'https://images.unsplash.com/photo-1559592413-7cec4d0cae2b?w=1200'
    UNION ALL SELECT 2, 'https://images.unsplash.com/photo-1510414842594-a61c69b5ae57?w=1200'
    UNION ALL SELECT 2, 'https://images.unsplash.com/photo-1755709986407-f72e45084ff2?w=1200'
    UNION ALL SELECT 2, 'https://images.unsplash.com/photo-1794108622357-22fc8fbc2fd5?w=1200'
    UNION ALL SELECT 2, 'https://images.unsplash.com/photo-1718942901200-d8b91e61e7d6?w=1200'
    UNION ALL SELECT 3, 'https://images.unsplash.com/photo-1501785888041-af3ef285b470?w=1200'
    UNION ALL SELECT 3, 'https://images.unsplash.com/photo-1464822759023-fed622ff2c3b?w=1200'
    UNION ALL SELECT 3, 'https://images.unsplash.com/photo-1665905905591-fb66b0496481?w=1200'
    UNION ALL SELECT 3, 'https://images.unsplash.com/photo-1788950874071-e1924c8da30a?w=1200'
    UNION ALL SELECT 3, 'https://images.unsplash.com/photo-1732098407342-6b6a05e3da3d?w=1200'
    UNION ALL SELECT 4, 'https://images.unsplash.com/photo-1510414842594-a61c69b5ae57?w=1200'
    UNION ALL SELECT 4, 'https://images.unsplash.com/photo-1500375592092-40eb2168fd21?w=1200'
    UNION ALL SELECT 4, 'https://images.unsplash.com/photo-1732243395944-cb3ff9311091?w=1200'
    UNION ALL SELECT 4, 'https://images.unsplash.com/photo-1582651957695-5986ea9576f4?w=1200'
    UNION ALL SELECT 4, 'https://images.unsplash.com/photo-1693282814784-649be45a459b?w=1200'
) AS images ON images.destination_id = d.id
WHERE t.status = 'active'
  AND NOT EXISTS (
      SELECT 1 FROM tour_images existing
      WHERE existing.tour_id = t.id AND existing.image_url = images.image_url
  );

COMMIT;
