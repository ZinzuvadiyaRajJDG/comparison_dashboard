USE cannabis_platform;

INSERT INTO competitors (client_id, name, slug, website)
SELECT id, name, slug, website
FROM clients
WHERE slug IN ('gynsyng', 'root22')
ON DUPLICATE KEY UPDATE name = VALUES(name), website = VALUES(website);

INSERT INTO competitors (client_id, name, slug, website)
SELECT id, 'Nirvana', 'nirvana', ''
FROM clients
WHERE slug = 'gynsyng'
ON DUPLICATE KEY UPDATE name = VALUES(name);
