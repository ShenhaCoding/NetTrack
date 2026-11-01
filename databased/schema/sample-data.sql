-- ============================================================
--  NetTrack sample data (optional)
--
--  Import this after schema.sql to fill NetTrack with 96 demo
--  devices, recent activity, a week of status counts and
--  each device's status history.
--  It replaces any devices you already have.
-- ============================================================

USE nettrack;

DELETE FROM status_changes;
DELETE FROM activity_logs;
DELETE FROM status_snapshots;
DELETE FROM devices;

INSERT INTO devices (name, type, ip_address, mac_address, location, manufacturer, notes, status, auto_check, last_checked_at, created_at) VALUES
    ('Core Router R-01', 'Router', '192.168.1.1', '00:1A:2B:3C:4D:5E', 'Server room', 'Cisco', NULL, 'online', 0, NULL, NOW() - INTERVAL 200 DAY),
    ('Router R-02', 'Router', '192.168.1.252', 'C0:4C:B0:16:31:B4', 'Admin Office', 'MikroTik', NULL, 'online', 0, NULL, NOW() - INTERVAL 63 DAY),
    ('Router R-03', 'Router', '192.168.1.253', '8C:D9:A2:CB:76:4A', 'Library', 'Cisco', NULL, 'online', 0, NULL, NOW() - INTERVAL 54 DAY),
    ('Router R-08', 'Router', '192.168.1.254', '74:68:CC:0D:52:59', 'Lab 6', 'MikroTik', NULL, 'online', 0, NULL, NOW() - INTERVAL 1 HOUR),
    ('Switch SW-01', 'Switch', '192.168.1.3', 'BC:64:A3:A1:9E:77', 'Server room', 'Cisco', NULL, 'online', 0, NULL, NOW() - INTERVAL 50 DAY),
    ('Switch SW-02', 'Switch', '192.168.1.2', '60:92:D6:B2:D0:D4', 'Lab 6', 'Cisco', NULL, 'offline', 0, NULL, NOW() - INTERVAL 39 DAY),
    ('Switch SW-03', 'Switch', '192.168.1.4', '78:6D:49:AD:9E:F0', 'Lab 1', 'TP-Link', NULL, 'online', 0, NULL, NOW() - INTERVAL 71 DAY),
    ('Switch SW-04', 'Switch', '192.168.1.5', '6C:1B:BB:D9:BB:D8', 'Lab 2', 'TP-Link', NULL, 'online', 0, NULL, NOW() - INTERVAL 91 DAY),
    ('Switch SW-05', 'Switch', '192.168.1.6', '18:F6:E1:38:04:E0', 'Lab 3', 'Cisco', NULL, 'online', 0, NULL, NOW() - INTERVAL 80 DAY),
    ('Switch SW-06', 'Switch', '192.168.1.7', '40:EB:2C:A5:CB:F5', 'Faculty', 'TP-Link', NULL, 'online', 0, NULL, NOW() - INTERVAL 30 DAY),
    ('Server SV-01', 'Server', '192.168.1.10', '44:B5:CB:35:6B:AF', 'Server room', 'Dell', 'Disk replacement scheduled.', 'maintenance', 0, NULL, NOW() - INTERVAL 86 DAY),
    ('Server SV-02', 'Server', '192.168.1.11', 'E0:AA:C6:46:6D:C3', 'Server room', 'HP', NULL, 'online', 0, NULL, NOW() - INTERVAL 21 DAY),
    ('Server SV-03', 'Server', '192.168.1.12', '9C:CA:3A:3B:54:63', 'Server room', 'Dell', NULL, 'online', 0, NULL, NOW() - INTERVAL 118 DAY),
    ('Server SV-04', 'Server', '192.168.1.13', 'B4:B7:D4:EB:ED:E1', 'Registrar', 'HP', NULL, 'online', 0, NULL, NOW() - INTERVAL 47 DAY),
    ('NetTrack Host (this PC)', 'Server', '127.0.0.1', NULL, 'This computer', 'Other', 'Points to this computer (127.0.0.1) so you can see automatic status checks working.', 'online', 1, NOW(), NOW() - INTERVAL 23 DAY),
    ('Access Point AP-24', 'Access Point', '192.168.1.24', '28:12:79:ED:F6:74', 'Faculty', 'Ubiquiti', NULL, 'online', 0, NULL, NOW() - INTERVAL 80 DAY),
    ('Access Point AP-25', 'Access Point', '192.168.1.25', '44:72:5B:F3:A2:E6', 'Library', 'TP-Link', NULL, 'online', 0, NULL, NOW() - INTERVAL 102 DAY),
    ('Access Point AP-26', 'Access Point', '192.168.1.26', '34:3A:00:70:A5:94', 'Lab 4', 'Ubiquiti', NULL, 'offline', 0, NULL, NOW() - INTERVAL 20 DAY),
    ('Printer PR-01', 'Printer', '192.168.1.50', '50:C3:ED:D7:39:B6', 'Faculty', 'Epson', NULL, 'online', 0, NULL, NOW() - INTERVAL 97 DAY),
    ('Printer PR-02', 'Printer', '192.168.1.51', '64:EF:61:C4:99:2C', 'Registrar', 'Brother', NULL, 'online', 0, NULL, NOW() - INTERVAL 75 DAY),
    ('Printer PR-03', 'Printer', '192.168.1.52', '44:EA:09:BB:9B:1C', 'Library', 'Canon', NULL, 'offline', 0, NULL, NOW() - INTERVAL 55 DAY),
    ('Printer PR-04', 'Printer', '192.168.1.53', 'C4:B0:F8:2C:B4:C4', 'Lab 1', 'Epson', NULL, 'online', 0, NULL, NOW() - INTERVAL 96 DAY),
    ('Printer PR-05', 'Printer', '192.168.1.54', '44:73:36:9E:B1:A4', 'Lab 4', 'Brother', 'Waiting for a new toner cartridge.', 'maintenance', 0, NULL, NOW() - INTERVAL 36 DAY),
    ('Printer PR-06', 'Printer', '192.168.1.55', '88:4C:D3:48:9A:48', 'Admin Office', 'Canon', NULL, 'online', 0, NULL, NOW() - INTERVAL 50 DAY),
    ('Lab 1 PC-01', 'PC', '192.168.11.101', 'A8:0F:8E:05:41:8F', 'Lab 1', 'Acer', NULL, 'offline', 0, NULL, NOW() - INTERVAL 36 DAY),
    ('Lab 1 PC-02', 'PC', '192.168.11.102', 'F0:52:93:1C:91:D9', 'Lab 1', 'Acer', 'Being reimaged by the lab technician.', 'maintenance', 0, NULL, NOW() - INTERVAL 50 DAY),
    ('Lab 1 PC-03', 'PC', '192.168.11.103', '1C:13:42:62:AF:EE', 'Lab 1', 'Acer', NULL, 'online', 0, NULL, NOW() - INTERVAL 45 DAY),
    ('Lab 1 PC-04', 'PC', '192.168.11.104', '88:A9:73:A5:B9:81', 'Lab 1', 'Acer', NULL, 'online', 0, NULL, NOW() - INTERVAL 53 DAY),
    ('Lab 1 PC-05', 'PC', '192.168.11.105', '24:BD:0D:D0:AE:5D', 'Lab 1', 'Acer', NULL, 'online', 0, NULL, NOW() - INTERVAL 115 DAY),
    ('Lab 1 PC-06', 'PC', '192.168.11.106', '70:D1:A4:0A:37:C2', 'Lab 1', 'Acer', NULL, 'offline', 0, NULL, NOW() - INTERVAL 29 DAY),
    ('Lab 1 PC-07', 'PC', '192.168.11.107', '8C:3E:5E:24:E0:D8', 'Lab 1', 'Acer', NULL, 'online', 0, NULL, NOW() - INTERVAL 49 DAY),
    ('Lab 1 PC-08', 'PC', '192.168.11.108', '84:62:3F:FF:9A:04', 'Lab 1', 'Acer', NULL, 'offline', 0, NULL, NOW() - INTERVAL 104 DAY),
    ('Lab 1 PC-09', 'PC', '192.168.11.109', '94:DD:B5:20:9B:C2', 'Lab 1', 'Acer', NULL, 'offline', 0, NULL, NOW() - INTERVAL 49 DAY),
    ('Lab 1 PC-10', 'PC', '192.168.11.110', 'C4:BF:16:E6:9D:B2', 'Lab 1', 'Acer', NULL, 'online', 0, NULL, NOW() - INTERVAL 67 DAY),
    ('Lab 1 PC-11', 'PC', '192.168.11.111', 'B0:75:A1:C5:D3:2E', 'Lab 1', 'Acer', NULL, 'online', 0, NULL, NOW() - INTERVAL 67 DAY),
    ('Lab 1 PC-12', 'PC', '192.168.11.112', 'AC:DB:EF:67:91:72', 'Lab 1', 'Acer', 'Being reimaged by the lab technician.', 'maintenance', 0, NULL, NOW() - INTERVAL 89 DAY),
    ('Lab 2 PC-01', 'PC', '192.168.12.101', 'D4:38:60:18:26:35', 'Lab 2', 'Lenovo', NULL, 'offline', 0, NULL, NOW() - INTERVAL 107 DAY),
    ('Lab 2 PC-02', 'PC', '192.168.12.102', 'D8:44:D7:48:B7:61', 'Lab 2', 'Lenovo', NULL, 'offline', 0, NULL, NOW() - INTERVAL 37 DAY),
    ('Lab 2 PC-03', 'PC', '192.168.12.103', '38:B2:D2:C7:20:11', 'Lab 2', 'Lenovo', NULL, 'offline', 0, NULL, NOW() - INTERVAL 98 DAY),
    ('Lab 2 PC-04', 'PC', '192.168.12.104', 'F4:49:C0:3F:4D:2F', 'Lab 2', 'Lenovo', NULL, 'offline', 0, NULL, NOW() - INTERVAL 32 DAY),
    ('Lab 2 PC-05', 'PC', '192.168.12.105', 'DC:C0:DB:17:3D:DE', 'Lab 2', 'Lenovo', NULL, 'online', 0, NULL, NOW() - INTERVAL 108 DAY),
    ('Lab 2 PC-06', 'PC', '192.168.12.106', 'A0:1F:22:F6:53:64', 'Lab 2', 'Lenovo', NULL, 'online', 0, NULL, NOW() - INTERVAL 49 DAY),
    ('Lab 2 PC-07', 'PC', '192.168.12.107', '04:69:FE:C7:8D:12', 'Lab 2', 'Lenovo', NULL, 'offline', 0, NULL, NOW() - INTERVAL 20 DAY),
    ('Lab 2 PC-08', 'PC', '192.168.12.108', '98:63:50:33:37:2F', 'Lab 2', 'Lenovo', NULL, 'offline', 0, NULL, NOW() - INTERVAL 90 DAY),
    ('Lab 2 PC-09', 'PC', '192.168.12.109', '70:86:A1:08:46:8E', 'Lab 2', 'Lenovo', NULL, 'offline', 0, NULL, NOW() - INTERVAL 35 DAY),
    ('Lab 2 PC-10', 'PC', '192.168.12.110', 'DC:31:FC:03:C0:35', 'Lab 2', 'Lenovo', NULL, 'online', 0, NULL, NOW() - INTERVAL 97 DAY),
    ('Lab 2 PC-11', 'PC', '192.168.12.111', '7C:53:A3:17:8B:ED', 'Lab 2', 'Lenovo', NULL, 'offline', 0, NULL, NOW() - INTERVAL 20 DAY),
    ('Lab 2 PC-12', 'PC', '192.168.12.112', '7C:31:7D:AC:1A:6A', 'Lab 2', 'Lenovo', NULL, 'offline', 0, NULL, NOW() - INTERVAL 75 DAY),
    ('Lab 3 PC-01', 'PC', '192.168.13.101', '48:67:22:5F:83:B0', 'Lab 3', 'HP', NULL, 'offline', 0, NULL, NOW() - INTERVAL 40 DAY),
    ('Lab 3 PC-02', 'PC', '192.168.13.102', 'E8:9D:E5:CA:9C:1C', 'Lab 3', 'HP', NULL, 'offline', 0, NULL, NOW() - INTERVAL 115 DAY),
    ('Lab 3 PC-03', 'PC', '192.168.13.103', '78:39:54:AD:C3:AE', 'Lab 3', 'HP', NULL, 'online', 0, NULL, NOW() - INTERVAL 113 DAY),
    ('Lab 3 PC-04', 'PC', '192.168.13.104', '6C:DC:90:BD:29:11', 'Lab 3', 'HP', NULL, 'offline', 0, NULL, NOW() - INTERVAL 35 DAY),
    ('Lab 3 PC-05', 'PC', '192.168.13.105', 'C4:78:3A:A0:31:85', 'Lab 3', 'HP', NULL, 'online', 0, NULL, NOW() - INTERVAL 91 DAY),
    ('Lab 3 PC-06', 'PC', '192.168.13.106', '00:59:B3:75:7F:36', 'Lab 3', 'HP', NULL, 'offline', 0, NULL, NOW() - INTERVAL 67 DAY),
    ('Lab 3 PC-07', 'PC', '192.168.13.107', 'F8:C0:EA:48:F3:5A', 'Lab 3', 'HP', NULL, 'offline', 0, NULL, NOW() - INTERVAL 106 DAY),
    ('Lab 3 PC-08', 'PC', '192.168.13.108', '64:2B:5B:C4:52:CC', 'Lab 3', 'HP', NULL, 'offline', 0, NULL, NOW() - INTERVAL 108 DAY),
    ('Lab 3 PC-09', 'PC', '192.168.13.109', 'C4:EB:89:DD:7B:20', 'Lab 3', 'HP', NULL, 'online', 0, NULL, NOW() - INTERVAL 81 DAY),
    ('Lab 3 PC-10', 'PC', '192.168.13.110', 'C4:3B:B0:A2:E4:D2', 'Lab 3', 'HP', 'Being reimaged by the lab technician.', 'maintenance', 0, NULL, NOW() - INTERVAL 69 DAY),
    ('Lab 3 PC-11', 'PC', '192.168.13.111', 'C4:61:5D:FB:B9:BF', 'Lab 3', 'HP', NULL, 'online', 0, NULL, NOW() - INTERVAL 62 DAY),
    ('Lab 3 PC-12', 'PC', '192.168.13.112', '8C:2F:42:82:4A:32', 'Lab 3', 'HP', NULL, 'online', 0, NULL, NOW() - INTERVAL 40 DAY),
    ('Lab 4 PC-01', 'PC', '192.168.14.101', 'A4:20:4B:B7:94:B8', 'Lab 4', 'Acer', NULL, 'online', 0, NULL, NOW() - INTERVAL 109 DAY),
    ('Lab 4 PC-02', 'PC', '192.168.14.102', '48:83:F9:29:88:18', 'Lab 4', 'Acer', NULL, 'online', 0, NULL, NOW() - INTERVAL 113 DAY),
    ('Lab 4 PC-03', 'PC', '192.168.14.103', 'F4:B4:E2:6B:12:9E', 'Lab 4', 'Acer', NULL, 'offline', 0, NULL, NOW() - INTERVAL 98 DAY),
    ('Lab 4 PC-04', 'PC', '192.168.14.104', 'F0:CE:5C:D3:8C:D7', 'Lab 4', 'Acer', NULL, 'offline', 0, NULL, NOW() - INTERVAL 63 DAY),
    ('Lab 4 PC-05', 'PC', '192.168.14.105', '08:C7:E6:40:79:3E', 'Lab 4', 'Acer', NULL, 'online', 0, NULL, NOW() - INTERVAL 29 DAY),
    ('Lab 4 PC-06', 'PC', '192.168.14.106', '1C:69:18:99:D0:A6', 'Lab 4', 'Acer', NULL, 'online', 0, NULL, NOW() - INTERVAL 48 DAY),
    ('Lab 4 PC-07', 'PC', '192.168.14.107', 'C8:5C:D4:80:AE:F9', 'Lab 4', 'Acer', NULL, 'online', 0, NULL, NOW() - INTERVAL 70 DAY),
    ('Lab 4 PC-08', 'PC', '192.168.14.108', 'F8:0A:9E:76:DF:7C', 'Lab 4', 'Acer', NULL, 'online', 0, NULL, NOW() - INTERVAL 104 DAY),
    ('Lab 4 PC-09', 'PC', '192.168.14.109', '0C:BD:09:A2:49:80', 'Lab 4', 'Acer', NULL, 'online', 0, NULL, NOW() - INTERVAL 95 DAY),
    ('Lab 4 PC-10', 'PC', '192.168.14.110', '4C:88:F2:60:9E:B5', 'Lab 4', 'Acer', NULL, 'offline', 0, NULL, NOW() - INTERVAL 79 DAY),
    ('Lab 4 PC-11', 'PC', '192.168.14.111', 'CC:7B:6C:49:6C:B0', 'Lab 4', 'Acer', NULL, 'offline', 0, NULL, NOW() - INTERVAL 82 DAY),
    ('Lab 4 PC-12', 'PC', '192.168.14.112', 'BC:40:98:1D:5A:31', 'Lab 4', 'Acer', 'Being reimaged by the lab technician.', 'maintenance', 0, NULL, NOW() - INTERVAL 87 DAY),
    ('Lab 5 PC-01', 'PC', '192.168.15.101', 'F0:E6:4F:8A:60:DF', 'Lab 5', 'Lenovo', NULL, 'online', 0, NULL, NOW() - INTERVAL 41 DAY),
    ('Lab 5 PC-02', 'PC', '192.168.15.102', '90:5E:BE:84:83:99', 'Lab 5', 'Lenovo', NULL, 'offline', 0, NULL, NOW() - INTERVAL 23 DAY),
    ('Lab 5 PC-03', 'PC', '192.168.15.103', 'EC:EC:59:61:25:60', 'Lab 5', 'Lenovo', NULL, 'offline', 0, NULL, NOW() - INTERVAL 97 DAY),
    ('Lab 5 PC-04', 'PC', '192.168.15.104', 'BC:B2:C8:95:30:CB', 'Lab 5', 'Lenovo', 'Being reimaged by the lab technician.', 'maintenance', 0, NULL, NOW() - INTERVAL 43 DAY),
    ('Lab 5 PC-05', 'PC', '192.168.15.105', 'A4:B9:A0:C2:F8:50', 'Lab 5', 'Lenovo', NULL, 'online', 0, NULL, NOW() - INTERVAL 104 DAY),
    ('Lab 5 PC-06', 'PC', '192.168.15.106', '5C:A3:9B:15:A7:BB', 'Lab 5', 'Lenovo', NULL, 'online', 0, NULL, NOW() - INTERVAL 41 DAY),
    ('Lab 5 PC-07', 'PC', '192.168.15.107', 'E4:76:94:AB:B6:0C', 'Lab 5', 'Lenovo', NULL, 'offline', 0, NULL, NOW() - INTERVAL 100 DAY),
    ('Lab 5 PC-08', 'PC', '192.168.15.108', 'E8:F1:F2:34:04:26', 'Lab 5', 'Lenovo', NULL, 'online', 0, NULL, NOW() - INTERVAL 72 DAY),
    ('Lab 5 PC-09', 'PC', '192.168.15.109', '40:8F:33:34:D4:2E', 'Lab 5', 'Lenovo', NULL, 'online', 0, NULL, NOW() - INTERVAL 113 DAY),
    ('Lab 5 PC-10', 'PC', '192.168.15.110', '20:28:0C:4C:87:B5', 'Lab 5', 'Lenovo', NULL, 'online', 0, NULL, NOW() - INTERVAL 28 DAY),
    ('Lab 5 PC-11', 'PC', '192.168.15.111', 'DC:51:8B:83:87:29', 'Lab 5', 'Lenovo', NULL, 'online', 0, NULL, NOW() - INTERVAL 50 DAY),
    ('Lab 5 PC-12', 'PC', '192.168.15.112', '48:50:C7:58:19:1F', 'Lab 5', 'Lenovo', NULL, 'offline', 0, NULL, NOW() - INTERVAL 33 DAY),
    ('Lab 6 PC-01', 'PC', '192.168.16.101', 'BC:15:30:F5:4D:79', 'Lab 6', 'HP', NULL, 'online', 0, NULL, NOW() - INTERVAL 40 DAY),
    ('Lab 6 PC-02', 'PC', '192.168.16.102', '10:7D:04:F9:76:E2', 'Lab 6', 'HP', NULL, 'online', 0, NULL, NOW() - INTERVAL 60 DAY),
    ('Lab 6 PC-03', 'PC', '192.168.16.103', '04:6D:1C:57:24:EF', 'Lab 6', 'HP', NULL, 'online', 0, NULL, NOW() - INTERVAL 29 DAY),
    ('Lab 6 PC-04', 'PC', '192.168.16.104', 'F4:B4:E6:33:1D:6C', 'Lab 6', 'HP', NULL, 'online', 0, NULL, NOW() - INTERVAL 23 DAY),
    ('Lab 6 PC-05', 'PC', '192.168.16.105', '48:52:1C:54:5B:7B', 'Lab 6', 'HP', NULL, 'online', 0, NULL, NOW() - INTERVAL 87 DAY),
    ('Lab 6 PC-06', 'PC', '192.168.16.106', '58:C8:88:AB:7E:5B', 'Lab 6', 'HP', NULL, 'online', 0, NULL, NOW() - INTERVAL 54 DAY),
    ('Lab 6 PC-07', 'PC', '192.168.16.107', 'D0:8B:55:13:51:D4', 'Lab 6', 'HP', NULL, 'online', 0, NULL, NOW() - INTERVAL 57 DAY),
    ('Lab 6 PC-08', 'PC', '192.168.16.108', '04:64:69:87:E9:E9', 'Lab 6', 'HP', NULL, 'online', 0, NULL, NOW() - INTERVAL 119 DAY),
    ('Lab 6 PC-09', 'PC', '192.168.16.109', '24:90:69:94:02:FE', 'Lab 6', 'HP', NULL, 'offline', 0, NULL, NOW() - INTERVAL 100 DAY),
    ('Lab 6 PC-10', 'PC', '192.168.16.110', '54:3C:C7:D6:7F:B0', 'Lab 6', 'HP', 'Being reimaged by the lab technician.', 'maintenance', 0, NULL, NOW() - INTERVAL 71 DAY),
    ('Lab 6 PC-11', 'PC', '192.168.16.111', 'D4:8B:2D:1C:11:52', 'Lab 6', 'HP', NULL, 'online', 0, NULL, NOW() - INTERVAL 55 DAY),
    ('Lab 6 PC-12', 'PC', '192.168.16.112', 'A4:43:B1:D6:0D:13', 'Lab 6', 'HP', NULL, 'online', 0, NULL, NOW() - INTERVAL 64 DAY);

-- Recent activity (user 1 = admin, NULL = done automatically by NetTrack)
INSERT INTO activity_logs (user_id, device_id, action, message, created_at) VALUES
    (1, (SELECT id FROM devices WHERE name = 'Switch SW-02'),       'updated',     'Switch SW-02 updated',               NOW() - INTERVAL 2 MINUTE),
    (1, (SELECT id FROM devices WHERE name = 'Access Point AP-24'), 'online',      'Access Point AP-24 marked online',   NOW() - INTERVAL 12 MINUTE),
    (1, (SELECT id FROM devices WHERE name = 'Router R-08'),        'added',       'Router R-08 added',                  NOW() - INTERVAL 1 HOUR),
    (1, (SELECT id FROM devices WHERE name = 'Server SV-01'),       'maintenance', 'Server SV-01 marked maintenance',    NOW() - INTERVAL 3 HOUR),
    (1, (SELECT id FROM devices WHERE name = 'Printer PR-03'),      'offline',     'Printer PR-03 marked offline',       NOW() - INTERVAL 6 HOUR),
    (1, (SELECT id FROM devices WHERE name = 'Switch SW-04'),       'updated',     'Switch SW-04 updated',               NOW() - INTERVAL 1 DAY);

-- Status history: each device has had its current status since the day it was added...
INSERT INTO status_changes (device_id, status, changed_at)
SELECT id, status, created_at FROM devices;

-- ...except these, which changed during the last week (matches the activity above)
UPDATE status_changes s JOIN devices d ON d.id = s.device_id
SET s.status = IF(d.name = 'Access Point AP-24', 'offline', 'online')
WHERE d.name IN ('Printer PR-03', 'Server SV-01', 'Access Point AP-24');

INSERT INTO status_changes (device_id, status, changed_at) VALUES
    ((SELECT id FROM devices WHERE name = 'Core Router R-01'),   'offline',     NOW() - INTERVAL 2 DAY),
    ((SELECT id FROM devices WHERE name = 'Core Router R-01'),   'online',      NOW() - INTERVAL 2 DAY + INTERVAL 25 MINUTE),
    ((SELECT id FROM devices WHERE name = 'Switch SW-01'),       'offline',     NOW() - INTERVAL 4 DAY),
    ((SELECT id FROM devices WHERE name = 'Switch SW-01'),       'online',      NOW() - INTERVAL 4 DAY + INTERVAL 70 MINUTE),
    ((SELECT id FROM devices WHERE name = 'Switch SW-01'),       'offline',     NOW() - INTERVAL 1 DAY),
    ((SELECT id FROM devices WHERE name = 'Switch SW-01'),       'online',      NOW() - INTERVAL 1 DAY + INTERVAL 10 MINUTE),
    ((SELECT id FROM devices WHERE name = 'Printer PR-03'),      'offline',     NOW() - INTERVAL 6 HOUR),
    ((SELECT id FROM devices WHERE name = 'Server SV-01'),       'maintenance', NOW() - INTERVAL 3 HOUR),
    ((SELECT id FROM devices WHERE name = 'Access Point AP-24'), 'online',      NOW() - INTERVAL 12 MINUTE);

-- Online devices for the past 6 days (today is saved automatically)
INSERT INTO status_snapshots (snapshot_date, total, online, offline, maintenance) VALUES
    (CURDATE() - INTERVAL 6 DAY, 95, 45, 42, 8),
    (CURDATE() - INTERVAL 5 DAY, 95, 53, 34, 8),
    (CURDATE() - INTERVAL 4 DAY, 95, 51, 36, 8),
    (CURDATE() - INTERVAL 3 DAY, 95, 55, 32, 8),
    (CURDATE() - INTERVAL 2 DAY, 95, 59, 28, 8),
    (CURDATE() - INTERVAL 1 DAY, 95, 48, 39, 8);
