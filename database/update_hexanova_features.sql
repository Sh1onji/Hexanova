-- =====================================================================================
-- Hexanova Agency - FEATURE UPDATE (non-destructive; safe to run more than once)
--
-- Adds what the new features need to an EXISTING hexanova database:
--   * package.image_path  - which picture the package card shows (the dynamic catalog replaces
--                           the hardcoded cards that used to live in nations/*.html)
--   * package.deleted_at  - "archived" marker: a package that has booking history is never hard-deleted
--                           (that would orphan booking records); it is archived instead
--   * backfills the real card text + picture of the 28 packages from the old nation pages.
--
-- It does NOT drop, truncate or overwrite any existing rows:
--   - descriptions are replaced ONLY where they still hold the seed placeholder ("Sample description for ...")
--   - image_path is filled ONLY where it is still NULL
--   - bookings, payments, travelers, schedules and prices are not touched.
--
-- Works on MySQL 8 and MariaDB (no "ADD COLUMN IF NOT EXISTS", which MySQL does not support).
-- Run:  mysql -u root -p hexanova < database/update_hexanova_features.sql   (or phpMyAdmin / HeidiSQL -> Import)
-- Fresh install order: schema.sql, seed.sql, then this file (it only adds the card text/pictures then).
-- =====================================================================================
USE hexanova;
SET NAMES utf8mb4;

-- ---- 1) package.image_path -------------------------------------------------------------------
SET @sql := (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE `package` ADD COLUMN image_path VARCHAR(255) NULL AFTER description',
    'DO 0')
  FROM information_schema.COLUMNS
 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'package' AND COLUMN_NAME = 'image_path');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ---- 2) package.deleted_at (archive marker) --------------------------------------------------
SET @sql := (SELECT IF(COUNT(*) = 0,
    'ALTER TABLE `package` ADD COLUMN deleted_at DATETIME NULL AFTER package_status',
    'DO 0')
  FROM information_schema.COLUMNS
 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'package' AND COLUMN_NAME = 'deleted_at');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ---- 3) index used by the catalog filters (active + not archived) -----------------------------
SET @sql := (SELECT IF(COUNT(*) = 0,
    'CREATE INDEX idx_package_catalog ON `package` (package_status, deleted_at, nation_id)',
    'DO 0')
  FROM information_schema.STATISTICS
 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'package' AND INDEX_NAME = 'idx_package_catalog');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ---- 4) backfill: real card description + picture (taken from the old nations/*.html cards) ----
-- Prices are NOT backfilled: package.rate_per_night in the database is the single source of truth.

-- Mondstadt
UPDATE `package` SET
  description = IF(description = CONCAT('Sample description for ', package_name, '.'), 'The City of Freedom, if you are a fellow traveller looking to kickstart your adventure into the heart of teyvat, we recommend you to visit this wonderful city known for its windmills, lush fields, and rolling hills.', description),
  image_path  = COALESCE(image_path, 'images/monstadt_package1.jpg')
 WHERE package_name = 'Mondstadt City' AND nation_id = (SELECT nation_id FROM nation WHERE nation_name = 'Mondstadt');
UPDATE `package` SET
  description = IF(description = CONCAT('Sample description for ', package_name, '.'), 'A village located in the area of Galesong hill, Spring vale is a place for those looking to explore and see another side of monstadt.', description),
  image_path  = COALESCE(image_path, 'images/Spring vale.webp')
 WHERE package_name = 'Springvale' AND nation_id = (SELECT nation_id FROM nation WHERE nation_name = 'Mondstadt');
UPDATE `package` SET
  description = IF(description = CONCAT('Sample description for ', package_name, '.'), 'A famous spot in Monstadt for both travellers and locals alike. its a great place to enjoy scenery, go fishing or participate in water activities with your friends or loved ones.', description),
  image_path  = COALESCE(image_path, 'images/Cider_Lake.webp')
 WHERE package_name = 'Cider Lake' AND nation_id = (SELECT nation_id FROM nation WHERE nation_name = 'Mondstadt');
UPDATE `package` SET
  description = IF(description = CONCAT('Sample description for ', package_name, '.'), 'Learn the history and religion of Monstadt, this area offers a look into one of Monstadt''s important areas.', description),
  image_path  = COALESCE(image_path, 'images/windrise.webp')
 WHERE package_name = 'Windrise' AND nation_id = (SELECT nation_id FROM nation WHERE nation_name = 'Mondstadt');

-- Liyue
UPDATE `package` SET
  description = IF(description = CONCAT('Sample description for ', package_name, '.'), 'The golden heart of Teyvat''s trade. Known for its bustling commerce, trade and delicacies you can only find in this nation.a perfect location for those looking to experience the heart of trade in Teyvat.', description),
  image_path  = COALESCE(image_path, 'images/Liyue_Harbour.png')
 WHERE package_name = 'Liyue Harbor' AND nation_id = (SELECT nation_id FROM nation WHERE nation_name = 'Liyue');
UPDATE `package` SET
  description = IF(description = CONCAT('Sample description for ', package_name, '.'), 'A tricky terrain and a mysterious ancient ruins, a place for those looking wanting to uncover the secrets of these beautiful lands.', description),
  image_path  = COALESCE(image_path, 'images/Jueyun karst.jpg')
 WHERE package_name = 'Jueyun Karst' AND nation_id = (SELECT nation_id FROM nation WHERE nation_name = 'Liyue');
UPDATE `package` SET
  description = IF(description = CONCAT('Sample description for ', package_name, '.'), 'A peaceful village nestled in the mountains of Liyue. Qingce village is known for its scenic views and architectures that encapsulate the culture of this nation.', description),
  image_path  = COALESCE(image_path, 'images/Qingce Village.jpg')
 WHERE package_name = 'Qingce Village' AND nation_id = (SELECT nation_id FROM nation WHERE nation_name = 'Liyue');
UPDATE `package` SET
  description = IF(description = CONCAT('Sample description for ', package_name, '.'), 'A forest of ancient pillars waiting to be explored, a great spot for exploration and for thoselooking for an exciting adventure not recommended for the faint of heart.', description),
  image_path  = COALESCE(image_path, 'images/Guyun Stone Forest.webp')
 WHERE package_name = 'Guyun Stone Forest' AND nation_id = (SELECT nation_id FROM nation WHERE nation_name = 'Liyue');

-- Inazuma
UPDATE `package` SET
  description = IF(description = CONCAT('Sample description for ', package_name, '.'), 'Come and stay in Hanamizaka, it is a suburb located north of the river cutting through the northern part of the city.', description),
  image_path  = COALESCE(image_path, 'images/Hanamizaka.webp')
 WHERE package_name = 'Hanamizaka Package' AND nation_id = (SELECT nation_id FROM nation WHERE nation_name = 'Inazuma');
UPDATE `package` SET
  description = IF(description = CONCAT('Sample description for ', package_name, '.'), 'Get comfortable in Tenryou, located just below Tenshukaku, and enjoy the lively commercial street.\n\n(Covers previous package benefits)', description),
  image_path  = COALESCE(image_path, 'images/inazuma-city.png')
 WHERE package_name = 'Tenryou Package' AND nation_id = (SELECT nation_id FROM nation WHERE nation_name = 'Inazuma');
UPDATE `package` SET
  description = IF(description = CONCAT('Sample description for ', package_name, '.'), 'Tenshukaku is where the Raiden Shogun resides.\n\nEnjoy exploring Tenshukaku, which was built during the Archon War and is one of the three parts that make up Inazuma City, the other two being Hanamizaka and Tenryou.\n\nThe Tenryou Commission Headquarters are also located inside Tenshukaku.\n\n(Covers previous package benefits)', description),
  image_path  = COALESCE(image_path, 'images/Tenshukaku.webp')
 WHERE package_name = 'Tenshukaku Package' AND nation_id = (SELECT nation_id FROM nation WHERE nation_name = 'Inazuma');
UPDATE `package` SET
  description = IF(description = CONCAT('Sample description for ', package_name, '.'), 'Set foot to a sacred shrine and experience the spiritual essence of Inazuma.\n\n(Covers previous package benefits).', description),
  image_path  = COALESCE(image_path, 'images/jared.jpg')
 WHERE package_name = 'Shrine Package' AND nation_id = (SELECT nation_id FROM nation WHERE nation_name = 'Inazuma');

-- Sumeru
UPDATE `package` SET
  description = IF(description = CONCAT('Sample description for ', package_name, '.'), 'The scholarly center of Teyvat. Wander the halls of the Akademiya and the buzz of the Grand Bazaar.', description),
  image_path  = COALESCE(image_path, 'images/Sumeru Akademia.jpg')
 WHERE package_name = 'Sumeru City' AND nation_id = (SELECT nation_id FROM nation WHERE nation_name = 'Sumeru');
UPDATE `package` SET
  description = IF(description = CONCAT('Sample description for ', package_name, '.'), 'A treetop village in the rainforest. Sleep among the treetops in a village that glows with rainforest magic.', description),
  image_path  = COALESCE(image_path, 'images/Vanarana.jpg')
 WHERE package_name = 'Vanarana' AND nation_id = (SELECT nation_id FROM nation WHERE nation_name = 'Sumeru');
UPDATE `package` SET
  description = IF(description = CONCAT('Sample description for ', package_name, '.'), 'A lively port town. Sunset harbor views, spice-scented markets, and lively seaside charm.', description),
  image_path  = COALESCE(image_path, 'images/Port Ormos.jpg')
 WHERE package_name = 'Port Ormos' AND nation_id = (SELECT nation_id FROM nation WHERE nation_name = 'Sumeru');
UPDATE `package` SET
  description = IF(description = CONCAT('Sample description for ', package_name, '.'), 'Experience desert culture, warm hospitality, and starry sand-dune nights.', description),
  image_path  = COALESCE(image_path, 'images/Aaru Village.jpg')
 WHERE package_name = 'Aaru Village' AND nation_id = (SELECT nation_id FROM nation WHERE nation_name = 'Sumeru');

-- Fontaine
UPDATE `package` SET
  description = IF(description = CONCAT('Sample description for ', package_name, '.'), 'As the heart of fontaine, this city is known for its elegance and grandeur. Explore itsbeautiful architecture, interact with its locals and experience what this nation has to offer.', description),
  image_path  = COALESCE(image_path, 'images/Court of fontaine.webp')
 WHERE package_name = 'Court of Fontaine' AND nation_id = (SELECT nation_id FROM nation WHERE nation_name = 'Fontaine');
UPDATE `package` SET
  description = IF(description = CONCAT('Sample description for ', package_name, '.'), 'One of the major harbor in Fontaine, a perfect place to experience the charmof this nation located in the sea.', description),
  image_path  = COALESCE(image_path, 'images/Romaritime harbor.jpg')
 WHERE package_name = 'Romaritime Harbor' AND nation_id = (SELECT nation_id FROM nation WHERE nation_name = 'Fontaine');
UPDATE `package` SET
  description = IF(description = CONCAT('Sample description for ', package_name, '.'), 'A port town with a relaxed athmosphere, Browse the shops, sample the local cuisine, and watch thelife go in this harbor.', description),
  image_path  = COALESCE(image_path, 'images/Lumidouce harbor.jpg')
 WHERE package_name = 'Lumidouce Harbor' AND nation_id = (SELECT nation_id FROM nation WHERE nation_name = 'Fontaine');
UPDATE `package` SET
  description = IF(description = CONCAT('Sample description for ', package_name, '.'), 'Watch the dramatic theatrics at fontaine''s grand opera house and court house, where Fontaine''s legal trials are presented almost like dramatic performances there.', description),
  image_path  = COALESCE(image_path, 'images/Opera epiclese.jpg')
 WHERE package_name LIKE 'Opera %picl%se' AND nation_id = (SELECT nation_id FROM nation WHERE nation_name = 'Fontaine');

-- Natlan
UPDATE `package` SET
  description = IF(description = CONCAT('Sample description for ', package_name, '.'), 'The roaring heart of Natlan''s passion for competition. Take your seat among the cheering crowds as champions from across the land face off in dazzling displays of skill and courage.', description),
  image_path  = COALESCE(image_path, 'images/Stadium_of_the_Sacred_Flame.webp')
 WHERE package_name = 'Stadium of the Sacred Flame' AND nation_id = (SELECT nation_id FROM nation WHERE nation_name = 'Natlan');
UPDATE `package` SET
  description = IF(description = CONCAT('Sample description for ', package_name, '.'), 'A tribe where warm waters, lush surroundings, and a welcoming spirit set the pace. Soak in the hot springs and let the fatigue of your body be washed away.', description),
  image_path  = COALESCE(image_path, 'images/People of the springs.jpg')
 WHERE package_name = 'People of the Springs' AND nation_id = (SELECT nation_id FROM nation WHERE nation_name = 'Natlan');
UPDATE `package` SET
  description = IF(description = CONCAT('Sample description for ', package_name, '.'), 'A tribe shaped by rhythm and resonance, where music, voices, and memory ring through the landscape.Listen to local performances, hear stories passed down through generations.', description),
  image_path  = COALESCE(image_path, 'images/Children of the echoes.webp')
 WHERE package_name = 'Children of the Echoes' AND nation_id = (SELECT nation_id FROM nation WHERE nation_name = 'Natlan');
UPDATE `package` SET
  description = IF(description = CONCAT('Sample description for ', package_name, '.'), 'Deep green forests and towering trees shelter this tribe, whose bond with nature runs deep.\n\nBe one with the forest and the ways of the people that lives within it.', description),
  image_path  = COALESCE(image_path, 'images/Scions of the canopy.webp')
 WHERE package_name = 'Scions of the Canopy' AND nation_id = (SELECT nation_id FROM nation WHERE nation_name = 'Natlan');

-- Snezhnaya
UPDATE `package` SET
  description = IF(description = CONCAT('Sample description for ', package_name, '.'), 'The capital of the frozen north, where snow-dusted streets meet bold, stately architecture. Stroll past warmly lit windows, browse local markets, and warm up with hearty stews and steaming drinks in cozy eateries.\n\nOur guides will show you the city''s best viewpoints, hidden cafés, and the traditions that keep its people cheerful through the long winters.', description),
  image_path  = COALESCE(image_path, 'images/Snezhnaya city.webp')
 WHERE package_name = 'Snezhnaya City' AND nation_id = (SELECT nation_id FROM nation WHERE nation_name = 'Snezhnaya');
UPDATE `package` SET
  description = IF(description = CONCAT('Sample description for ', package_name, '.'), 'A majestic landmark rising above the icy landscape, as grand and imposing as it is beautiful, this palace showcases the nation''s grand architecture and history.\n\nThis grand palace cannot be accessed without any permission or invitation, but this spectacular area can still be admired.', description),
  image_path  = COALESCE(image_path, 'images/zapolyarny-palace.webp')
 WHERE package_name = 'Zapolyarny Palace' AND nation_id = (SELECT nation_id FROM nation WHERE nation_name = 'Snezhnaya');
UPDATE `package` SET
  description = IF(description = CONCAT('Sample description for ', package_name, '.'), 'Enjoy a slow everyday local life in this coastal settlement that is rich in culture, local architecture, and experiences that can only be expeienced in this part of the world.', description),
  image_path  = COALESCE(image_path, 'images/Morepesok.webp')
 WHERE package_name = 'Morepesok' AND nation_id = (SELECT nation_id FROM nation WHERE nation_name = 'Snezhnaya');
UPDATE `package` SET
  description = IF(description = CONCAT('Sample description for ', package_name, '.'), 'Explore the bustling north of snezhnaya and experience its athmosphere and snowy landscapes that make it an an exciting and challenging destination for travellers.', description),
  image_path  = COALESCE(image_path, 'images/Nod Krai.jpg')
 WHERE package_name = 'Nod Krai' AND nation_id = (SELECT nation_id FROM nation WHERE nation_name = 'Snezhnaya');

-- Done. Check:  SELECT package_id, package_name, image_path, package_status, deleted_at FROM `package`;
