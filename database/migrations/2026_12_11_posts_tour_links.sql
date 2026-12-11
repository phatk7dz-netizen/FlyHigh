-- Link travel articles to the matching tour so article pages can show tour details.
ALTER TABLE posts
    ADD COLUMN tour_id INT UNSIGNED NULL AFTER author_id,
    ADD CONSTRAINT fk_posts_tour FOREIGN KEY (tour_id) REFERENCES tours (id) ON DELETE SET NULL;
