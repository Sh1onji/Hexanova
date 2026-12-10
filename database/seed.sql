-- Hexanova seed data. Run AFTER schema.sql.
USE hexanova;
SET SQL_SAFE_UPDATES = 0;   -- MySQL Workbench blocks UPDATE without a key by default (Error 1175)

-- TEST ACCOUNTS (also in README):
--   Director  (admin table)    username: director               password: Admin@123
--   Customer  (traveler table) email:    traveler@hexanova.test  password: Traveler@123
--   Customer  (traveler table) email:    kazuha@hexanova.test    password: Traveler@123

INSERT INTO admin (username,password_hash) VALUES ('director','$2y$10$bHAldUzK/j3nAf25i3sU8.LSY7kn9sDLqFGNpSeNGKEgOCPuCzo56');

INSERT INTO nation (nation_name,tagline,description) VALUES
('Mondstadt','The Land of Freedom','Sample overview of Mondstadt.'),
('Liyue','The Land of Contracts','Sample overview of Liyue.'),
('Inazuma','The Land of the Gods','Sample overview of Inazuma.'),
('Sumeru','The Land of Wisdom','Sample overview of Sumeru.'),
('Fontaine','The Land of Justice','Sample overview of Fontaine.'),
('Natlan','The Land of War','Sample overview of Natlan.'),
('Snezhnaya','The Land of Cryo','Sample overview of Snezhnaya.');

INSERT INTO `package` (nation_id,package_name,description,rate_per_night,max_group_size,package_status) VALUES
((SELECT nation_id FROM nation WHERE nation_name='Fontaine'),'Court of Fontaine','Sample description for Court of Fontaine.',6500.00,10,'active'),
((SELECT nation_id FROM nation WHERE nation_name='Fontaine'),'Romaritime Harbor','Sample description for Romaritime Harbor.',5500.00,10,'active'),
((SELECT nation_id FROM nation WHERE nation_name='Fontaine'),'Lumidouce Harbor','Sample description for Lumidouce Harbor.',5000.00,10,'active'),
((SELECT nation_id FROM nation WHERE nation_name='Fontaine'),'Opera Épiclèse','Sample description for Opera Épiclèse.',7000.00,10,'active'),
((SELECT nation_id FROM nation WHERE nation_name='Inazuma'),'Hanamizaka Package','Sample description for Hanamizaka Package.',4000.00,10,'active'),
((SELECT nation_id FROM nation WHERE nation_name='Inazuma'),'Tenryou Package','Sample description for Tenryou Package.',5500.00,10,'active'),
((SELECT nation_id FROM nation WHERE nation_name='Inazuma'),'Tenshukaku Package','Sample description for Tenshukaku Package.',7500.00,10,'active'),
((SELECT nation_id FROM nation WHERE nation_name='Inazuma'),'Shrine Package','Sample description for Shrine Package.',9000.00,10,'active'),
((SELECT nation_id FROM nation WHERE nation_name='Liyue'),'Liyue Harbor','Sample description for Liyue Harbor.',5000.00,10,'active'),
((SELECT nation_id FROM nation WHERE nation_name='Liyue'),'Jueyun Karst','Sample description for Jueyun Karst.',4200.00,10,'active'),
((SELECT nation_id FROM nation WHERE nation_name='Liyue'),'Qingce Village','Sample description for Qingce Village.',3500.00,10,'active'),
((SELECT nation_id FROM nation WHERE nation_name='Liyue'),'Guyun Stone Forest','Sample description for Guyun Stone Forest.',4800.00,10,'active'),
((SELECT nation_id FROM nation WHERE nation_name='Mondstadt'),'Mondstadt City','Sample description for Mondstadt City.',4500.00,10,'active'),
((SELECT nation_id FROM nation WHERE nation_name='Mondstadt'),'Springvale','Sample description for Springvale.',3200.00,10,'active'),
((SELECT nation_id FROM nation WHERE nation_name='Mondstadt'),'Cider Lake','Sample description for Cider Lake.',3800.00,10,'active'),
((SELECT nation_id FROM nation WHERE nation_name='Mondstadt'),'Windrise','Sample description for Windrise.',3500.00,10,'active'),
((SELECT nation_id FROM nation WHERE nation_name='Natlan'),'Stadium of the Sacred Flame','Sample description for Stadium of the Sacred Flame.',6000.00,10,'active'),
((SELECT nation_id FROM nation WHERE nation_name='Natlan'),'People of the Springs','Sample description for People of the Springs.',5200.00,10,'active'),
((SELECT nation_id FROM nation WHERE nation_name='Natlan'),'Children of the Echoes','Sample description for Children of the Echoes.',4800.00,10,'active'),
((SELECT nation_id FROM nation WHERE nation_name='Natlan'),'Scions of the Canopy','Sample description for Scions of the Canopy.',4500.00,10,'active'),
((SELECT nation_id FROM nation WHERE nation_name='Snezhnaya'),'Snezhnaya City','Sample description for Snezhnaya City.',7000.00,10,'active'),
((SELECT nation_id FROM nation WHERE nation_name='Snezhnaya'),'Zapolyarny Palace','Sample description for Zapolyarny Palace.',9500.00,10,'active'),
((SELECT nation_id FROM nation WHERE nation_name='Snezhnaya'),'Morepesok','Sample description for Morepesok.',5500.00,10,'active'),
((SELECT nation_id FROM nation WHERE nation_name='Snezhnaya'),'Nod Krai','Sample description for Nod Krai.',6500.00,10,'active'),
((SELECT nation_id FROM nation WHERE nation_name='Sumeru'),'Sumeru City','Sample description for Sumeru City.',5500.00,10,'active'),
((SELECT nation_id FROM nation WHERE nation_name='Sumeru'),'Vanarana','Sample description for Vanarana.',4800.00,10,'active'),
((SELECT nation_id FROM nation WHERE nation_name='Sumeru'),'Port Ormos','Sample description for Port Ormos.',4200.00,10,'active'),
((SELECT nation_id FROM nation WHERE nation_name='Sumeru'),'Aaru Village','Sample description for Aaru Village.',3800.00,10,'active');

-- Two upcoming departures per package (dates are relative to the day you import); slots start at max_group_size
INSERT INTO package_schedule (package_id,departure_date,return_date,available_slots,schedule_status)
SELECT package_id, DATE_ADD(CURDATE(), INTERVAL 30 DAY), DATE_ADD(CURDATE(), INTERVAL 34 DAY), max_group_size, 'open' FROM `package`;
INSERT INTO package_schedule (package_id,departure_date,return_date,available_slots,schedule_status)
SELECT package_id, DATE_ADD(CURDATE(), INTERVAL 60 DAY), DATE_ADD(CURDATE(), INTERVAL 64 DAY), max_group_size, 'open' FROM `package`;

-- Travelers: two customer accounts (with password) + other people travelling (no password = cannot log in)
INSERT INTO traveler (full_name,email,phone_number,password_hash) VALUES
('Lumine Traveler','traveler@hexanova.test','09123456789','$2y$10$umQs7nM3aT9KR1QX3m9iCeLIbVSs/XXXeh.U2V/AgMXGfr1jv67bO'),
('Kazuha Kaedehara','kazuha@hexanova.test','09172223333','$2y$10$8ls14AhY.7Nj/G3t34dTq.zxMBXfHbLdHhU0LV0tes/PO0v1lpSSO'),
('Paimon Guide',NULL,NULL,NULL),
('Nilou Dancer','nilou@example.com','09185550101',NULL),
('Tighnari Ranger',NULL,'09185550102',NULL),
('Furina Actor','furina@example.com',NULL,NULL),
('Aether Traveler',NULL,NULL,NULL);

INSERT INTO booking (traveler_id,schedule_id,booking_reference,booking_date,number_of_travelers,total_amount,booking_status,payment_deadline)
VALUES ((SELECT traveler_id FROM traveler WHERE email='traveler@hexanova.test'),
(SELECT s.schedule_id FROM package_schedule s JOIN `package` p ON p.package_id=s.package_id WHERE p.package_name='Liyue Harbor' ORDER BY s.departure_date LIMIT 1),
'HXN-K7Q2M1',DATE_SUB(NOW(), INTERVAL 70 DAY),2,40000.00,'confirmed',DATE_ADD(NOW(), INTERVAL 5 DAY));
INSERT INTO booking_item (booking_id,description,quantity,unit_price) VALUES ((SELECT booking_id FROM booking WHERE booking_reference='HXN-K7Q2M1'),'Liyue Harbor - 4 nights per traveler',2,20000.00);

INSERT INTO booking (traveler_id,schedule_id,booking_reference,booking_date,number_of_travelers,total_amount,booking_status,payment_deadline)
VALUES ((SELECT traveler_id FROM traveler WHERE email='traveler@hexanova.test'),
(SELECT s.schedule_id FROM package_schedule s JOIN `package` p ON p.package_id=s.package_id WHERE p.package_name='Cider Lake' ORDER BY s.departure_date LIMIT 1),
'HXN-P4X9TB',DATE_SUB(NOW(), INTERVAL 2 DAY),1,15200.00,'pending',DATE_ADD(NOW(), INTERVAL 3 DAY));
INSERT INTO booking_item (booking_id,description,quantity,unit_price) VALUES ((SELECT booking_id FROM booking WHERE booking_reference='HXN-P4X9TB'),'Cider Lake - 4 nights per traveler',1,15200.00);

INSERT INTO booking (traveler_id,schedule_id,booking_reference,booking_date,number_of_travelers,total_amount,booking_status,payment_deadline)
VALUES ((SELECT traveler_id FROM traveler WHERE email='kazuha@hexanova.test'),
(SELECT s.schedule_id FROM package_schedule s JOIN `package` p ON p.package_id=s.package_id WHERE p.package_name='Sumeru City' ORDER BY s.departure_date LIMIT 1),
'HXN-R2D8WN',DATE_SUB(NOW(), INTERVAL 40 DAY),3,66000.00,'confirmed',DATE_ADD(NOW(), INTERVAL 6 DAY));
INSERT INTO booking_item (booking_id,description,quantity,unit_price) VALUES ((SELECT booking_id FROM booking WHERE booking_reference='HXN-R2D8WN'),'Sumeru City - 4 nights per traveler',3,22000.00);

INSERT INTO booking (traveler_id,schedule_id,booking_reference,booking_date,number_of_travelers,total_amount,booking_status,payment_deadline)
VALUES ((SELECT traveler_id FROM traveler WHERE email='kazuha@hexanova.test'),
(SELECT s.schedule_id FROM package_schedule s JOIN `package` p ON p.package_id=s.package_id WHERE p.package_name='Opera Épiclèse' ORDER BY s.departure_date LIMIT 1),
'HXN-F6C3ZA',DATE_SUB(NOW(), INTERVAL 1 DAY),2,56000.00,'pending',DATE_ADD(NOW(), INTERVAL 2 DAY));
INSERT INTO booking_item (booking_id,description,quantity,unit_price) VALUES ((SELECT booking_id FROM booking WHERE booking_reference='HXN-F6C3ZA'),'Opera Épiclèse - 4 nights per traveler',2,28000.00);

INSERT INTO booking (traveler_id,schedule_id,booking_reference,booking_date,number_of_travelers,total_amount,booking_status,payment_deadline)
VALUES ((SELECT traveler_id FROM traveler WHERE email='kazuha@hexanova.test'),
(SELECT s.schedule_id FROM package_schedule s JOIN `package` p ON p.package_id=s.package_id WHERE p.package_name='Nod Krai' ORDER BY s.departure_date LIMIT 1),
'HXN-V9L5HE',DATE_SUB(NOW(), INTERVAL 20 DAY),1,26000.00,'cancelled',DATE_ADD(NOW(), INTERVAL -1 DAY));
INSERT INTO booking_item (booking_id,description,quantity,unit_price) VALUES ((SELECT booking_id FROM booking WHERE booking_reference='HXN-V9L5HE'),'Nod Krai - 4 nights per traveler',1,26000.00);

INSERT INTO booking (traveler_id,schedule_id,booking_reference,booking_date,number_of_travelers,total_amount,booking_status,payment_deadline)
VALUES ((SELECT traveler_id FROM traveler WHERE email='traveler@hexanova.test'),
(SELECT s.schedule_id FROM package_schedule s JOIN `package` p ON p.package_id=s.package_id WHERE p.package_name='Hanamizaka Package' ORDER BY s.departure_date LIMIT 1),
'HXN-J3Y7UG',DATE_SUB(NOW(), INTERVAL 5 DAY),2,32000.00,'confirmed',DATE_ADD(NOW(), INTERVAL 4 DAY));
INSERT INTO booking_item (booking_id,description,quantity,unit_price) VALUES ((SELECT booking_id FROM booking WHERE booking_reference='HXN-J3Y7UG'),'Hanamizaka Package - 4 nights per traveler',2,16000.00);

INSERT INTO booking_traveler (booking_id,traveler_id,traveler_type,passenger_status) VALUES
((SELECT booking_id FROM booking WHERE booking_reference='HXN-K7Q2M1'),(SELECT traveler_id FROM traveler WHERE full_name='Lumine Traveler'),'adult','confirmed'),
((SELECT booking_id FROM booking WHERE booking_reference='HXN-K7Q2M1'),(SELECT traveler_id FROM traveler WHERE full_name='Paimon Guide'),'child','confirmed'),
((SELECT booking_id FROM booking WHERE booking_reference='HXN-P4X9TB'),(SELECT traveler_id FROM traveler WHERE full_name='Lumine Traveler'),'adult','confirmed'),
((SELECT booking_id FROM booking WHERE booking_reference='HXN-R2D8WN'),(SELECT traveler_id FROM traveler WHERE full_name='Kazuha Kaedehara'),'adult','confirmed'),
((SELECT booking_id FROM booking WHERE booking_reference='HXN-R2D8WN'),(SELECT traveler_id FROM traveler WHERE full_name='Nilou Dancer'),'adult','confirmed'),
((SELECT booking_id FROM booking WHERE booking_reference='HXN-R2D8WN'),(SELECT traveler_id FROM traveler WHERE full_name='Tighnari Ranger'),'adult','confirmed'),
((SELECT booking_id FROM booking WHERE booking_reference='HXN-F6C3ZA'),(SELECT traveler_id FROM traveler WHERE full_name='Kazuha Kaedehara'),'adult','confirmed'),
((SELECT booking_id FROM booking WHERE booking_reference='HXN-F6C3ZA'),(SELECT traveler_id FROM traveler WHERE full_name='Furina Actor'),'adult','confirmed'),
((SELECT booking_id FROM booking WHERE booking_reference='HXN-V9L5HE'),(SELECT traveler_id FROM traveler WHERE full_name='Kazuha Kaedehara'),'adult','cancelled'),
((SELECT booking_id FROM booking WHERE booking_reference='HXN-J3Y7UG'),(SELECT traveler_id FROM traveler WHERE full_name='Lumine Traveler'),'adult','confirmed'),
((SELECT booking_id FROM booking WHERE booking_reference='HXN-J3Y7UG'),(SELECT traveler_id FROM traveler WHERE full_name='Aether Traveler'),'adult','confirmed');

INSERT INTO payment (booking_id,payment_date,amount,payment_method,payment_status) VALUES
((SELECT booking_id FROM booking WHERE booking_reference='HXN-K7Q2M1'),DATE_SUB(NOW(), INTERVAL 68 DAY),40000.00,'gcash','paid'),
((SELECT booking_id FROM booking WHERE booking_reference='HXN-R2D8WN'),DATE_SUB(NOW(), INTERVAL 38 DAY),66000.00,'card','paid'),
((SELECT booking_id FROM booking WHERE booking_reference='HXN-J3Y7UG'),DATE_SUB(NOW(), INTERVAL 4 DAY),32000.00,'maya','paid'),
((SELECT booking_id FROM booking WHERE booking_reference='HXN-V9L5HE'),DATE_SUB(NOW(), INTERVAL 15 DAY),26000.00,'card','refunded');

-- Reduce available slots for active (pending/confirmed) bookings, as the booking workflow does (design paper step 8)
UPDATE package_schedule s SET available_slots = available_slots - COALESCE((SELECT SUM(b.number_of_travelers) FROM booking b WHERE b.schedule_id=s.schedule_id AND b.booking_status IN ('pending','confirmed')),0);

INSERT INTO inquiry (name,email,message,inquiry_status,response_message) VALUES
('Sample Visitor','visitor@example.com','How much for a group of 4 in Liyue?','Pending',NULL),
('Another Visitor','another@example.com','Is the Natlan package open next month?','Responded','Yes, there are open departures. Please see the Natlan page.');

SET SQL_SAFE_UPDATES = 1;
