-- Mic Test Lab Seed Data
-- AK23 Studio Kits

-- =====================================================
-- Seed Data: Brands
-- =====================================================

INSERT INTO mic_brands (name, slug) VALUES 
('Shure', 'shure'),
('Rode', 'rode'),
('Audio-Technica', 'audio-technica'),
('AKG', 'akg'),
('Neumann', 'neumann'),
('Sennheiser', 'sennheiser'),
('Blue', 'blue'),
('Warm Audio', 'warm-audio'),
('Lewitt', 'lewitt')
ON DUPLICATE KEY UPDATE name = name;

-- =====================================================
-- Seed Data: Types
-- =====================================================

INSERT INTO mic_types (name, slug, description) VALUES 
('Dynamic', 'dynamic', 'Dynamic microphones are rugged and can handle high sound pressure levels.'),
('Condenser', 'condenser', 'Condenser microphones offer superior sensitivity and detail.'),
('USB', 'usb', 'USB microphones connect directly to computers for digital recording.'),
('Ribbon', 'ribbon', 'Ribbon microphones offer warm, natural sound reproduction.'),
('Lavalier', 'lavalier', 'Small clip-on microphones for hands-free recording.')
ON DUPLICATE KEY UPDATE name = name;

-- =====================================================
-- Seed Data: Microphones
-- =====================================================

INSERT INTO mic_tests (name, slug, brand, mic_type, price, short_description, full_description, frequency_response, polar_pattern, connectivity, impedance, status, featured) VALUES 
('Shure SM7B', 'shure-sm7b', 'Shure', 'Dynamic', 399.00, 'The industry standard for broadcast and podcasting', 'The Shure SM7B is a legendary microphone that has been the go-to choice for professional broadcasters, podcasters, and voice-over artists for decades. Its smooth, flat, wide-range frequency response accommodates both music and speech.', '50Hz - 20kHz', 'Cardioid', 'XLR', '310 ohms', 'active', 1),
('Rode NT1 5th Gen', 'rode-nt1-5th-gen', 'Rode', 'Condenser', 279.00, 'Ultra-quiet cardioid condenser microphone', 'The Rode NT1 5th Gen is the latest iteration of Rode\'s iconic NT1 studio microphone. It features a revolutionary new capsule design, incredibly low self-noise, and premium build quality.', '20Hz - 20kHz', 'Cardioid', 'XLR/USB-C', '10 ohms', 'active', 1),
('Audio-Technica AT2020', 'audio-technica-at2020', 'Audio-Technica', 'Condenser', 149.00, 'Professional side-address condenser', 'The Audio-Technica AT2020 is a side-address condenser microphone designed for project/home studio applications. Its fixed-charge back plate helps deliver detailed audio reproduction.', '20Hz - 20kHz', 'Cardioid', 'XLR', '100 ohms', 'active', 1),
('AKG C414 XLII', 'akg-c414-xlii', 'AKG', 'Condenser', 1299.00, 'Legendary multipattern condenser', 'The AKG C414 XLII is one of the most versatile and used microphones in professional recording. It offers 9 pickup patterns and exceptional clarity.', '20Hz - 20kHz', '9 polar patterns', 'XLR', '200 ohms', 'active', 1),
('Neumann U87 Ai', 'neumann-u87-ai', 'Neumann', 'Condenser', 3990.00, 'The classic studio condenser microphone', 'The Neumann U87 Ai is the definitive studio microphone. Its large dual-diaphragm capsule and legendary transformer make it the choice for vocals worldwide.', '20Hz - 20kHz', 'Omni/Cardioid/Figure-8', 'XLR', '200 ohms', 'active', 1),
('Sennheiser MD 441', 'sennheiser-md-441', 'Sennheiser', 'Dynamic', 999.00, 'Premium broadcast dynamic microphone', 'The Sennheiser MD 441-U is a legendary dynamic microphone with five-position bass roll-off and brilliant, transparent sound reproduction.', '40Hz - 20kHz', 'Super-cardioid', 'XLR', '200 ohms', 'active', 1),
('Blue Ember', 'blue-ember', 'Blue', 'Condenser', 169.00, 'Professional compact condenser', 'The Blue Ember is a compact, side-address condenser microphone with a custom hand-tuned capsule for professional recording.', '38Hz - 20kHz', 'Cardioid', 'XLR', '16 ohms', 'active', 0),
('Warm Audio WA-47jr', 'warm-audio-wa-47jr', 'Warm Audio', 'Condenser', 299.00, 'Faithful reproduction of classic 47', 'The Warm Audio WA-47jr is a compact, transformer-less reproduction of the classic U47. It delivers that warm, vintage tone at an affordable price.', '20Hz - 20kHz', 'Cardioid', 'XLR', '100 ohms', 'active', 0),
('Lewitt MTP 550 DM', 'lewitt-mtp-550-dm', 'Lewitt', 'Dynamic', 259.00, 'Compact handheld dynamic microphone', 'The Lewitt MTP 550 DM is a compact dynamic handheld microphone with a precise cardioid polar pattern, designed for live performances and studio work.', '60Hz - 16kHz', 'Cardioid', 'XLR', '300 ohms', 'active', 0),
('Shure SM58', 'shure-sm58', 'Shure', 'Dynamic', 99.00, 'Industry standard live vocal mic', 'The Shure SM58 is the world\'s most popular live vocal microphone. Its quality and durability make it a staple in live sound.', '50Hz - 15kHz', 'Cardioid', 'XLR', '300 ohms', 'active', 0)
ON DUPLICATE KEY UPDATE name = name;

-- =====================================================
-- Sample Audio Tests (Placeholders - in production these would be actual audio files)
-- =====================================================

INSERT INTO mic_audio_tests (mic_id, test_type, audio_file, waveform_json, duration) VALUES 
(1, 'male_voice', '/uploads/mic-tests/audio/shure-sm7b-male.mp3', '[{"time":0,"amplitude":0.2},{"time":1,"amplitude":0.4},{"time":2,"amplitude":0.6}]', 15.00),
(1, 'female_voice', '/uploads/mic-tests/audio/shure-sm7b-female.mp3', '[{"time":0,"amplitude":0.2},{"time":1,"amplitude":0.5},{"time":2,"amplitude":0.7}]', 15.00),
(1, 'podcast', '/uploads/mic-tests/audio/shure-sm7b-podcast.mp3', '[{"time":0,"amplitude":0.3},{"time":1,"amplitude":0.4},{"time":2,"amplitude":0.5}]', 20.00),
(1, 'guitar', '/uploads/mic-tests/audio/shure-sm7b-guitar.mp3', '[{"time":0,"amplitude":0.4},{"time":1,"amplitude":0.5},{"time":2,"amplitude":0.6}]', 10.00),
(1, 'drum', '/uploads/mic-tests/audio/shure-sm7b-drum.mp3', '[{"time":0,"amplitude":0.5},{"time":1,"amplitude":0.7},{"time":2,"amplitude":0.9}]', 8.00),
(2, 'male_voice', '/uploads/mic-tests/audio/rode-nt1-male.mp3', '[{"time":0,"amplitude":0.3},{"time":1,"amplitude":0.5},{"time":2,"amplitude":0.7}]', 15.00),
(2, 'female_voice', '/uploads/mic-tests/audio/rode-nt1-female.mp3', '[{"time":0,"amplitude":0.3},{"time":1,"amplitude":0.6},{"time":2,"amplitude":0.8}]', 15.00),
(2, 'podcast', '/uploads/mic-tests/audio/rode-nt1-podcast.mp3', '[{"time":0,"amplitude":0.4},{"time":1,"amplitude":0.5},{"time":2,"amplitude":0.6}]', 20.00),
(2, 'guitar', '/uploads/mic-tests/audio/rode-nt1-guitar.mp3', '[{"time":0,"amplitude":0.5},{"time":1,"amplitude":0.6},{"time":2,"amplitude":0.7}]', 10.00),
(2, 'drum', '/uploads/mic-tests/audio/rode-nt1-drum.mp3', '[{"time":0,"amplitude":0.6},{"time":1,"amplitude":0.8},{"time":2,"amplitude":0.9}]', 8.00),
(3, 'male_voice', '/uploads/mic-tests/audio/at2020-male.mp3', '[{"time":0,"amplitude":0.2},{"time":1,"amplitude":0.4},{"time":2,"amplitude":0.6}]', 15.00),
(3, 'female_voice', '/uploads/mic-tests/audio/at2020-female.mp3', '[{"time":0,"amplitude":0.2},{"time":1,"amplitude":0.5},{"time":2,"amplitude":0.7}]', 15.00),
(4, 'male_voice', '/uploads/mic-tests/audio/akg-c414-male.mp3', '[{"time":0,"amplitude":0.3},{"time":1,"amplitude":0.5},{"time":2,"amplitude":0.7}]', 15.00),
(4, 'female_voice', '/uploads/mic-tests/audio/akg-c414-female.mp3', '[{"time":0,"amplitude":0.3},{"time":1,"amplitude":0.6},{"time":2,"amplitude":0.8}]', 15.00),
(5, 'male_voice', '/uploads/mic-tests/audio/u87-male.mp3', '[{"time":0,"amplitude":0.4},{"time":1,"amplitude":0.6},{"time":2,"amplitude":0.8}]', 15.00),
(5, 'female_voice', '/uploads/mic-tests/audio/u87-female.mp3', '[{"time":0,"amplitude":0.4},{"time":1,"amplitude":0.7},{"time":2,"amplitude":0.9}]', 15.00),
(6, 'male_voice', '/uploads/mic-tests/audio/md441-male.mp3', '[{"time":0,"amplitude":0.2},{"time":1,"amplitude":0.4},{"time":2,"amplitude":0.5}]', 15.00)
ON DUPLICATE KEY UPDATE audio_file = audio_file;

-- =====================================================
-- Sample Media (Placeholder thumbnails)
-- =====================================================

INSERT INTO mic_test_media (mic_id, media_type, file_path, label, sort_order) VALUES 
(1, 'image', '/uploads/mic-tests/images/shure-sm7b.jpg', 'Main', 1),
(2, 'image', '/uploads/mic-tests/images/rode-nt1.jpg', 'Main', 1),
(3, 'image', '/uploads/mic-tests/images/at2020.jpg', 'Main', 1),
(4, 'image', '/uploads/mic-tests/images/akg-c414.jpg', 'Main', 1),
(5, 'image', '/uploads/mic-tests/images/u87.jpg', 'Main', 1),
(6, 'image', '/uploads/mic-tests/images/md441.jpg', 'Main', 1),
(7, 'image', '/uploads/mic-tests/images/blue-ember.jpg', 'Main', 1),
(8, 'image', '/uploads/mic-tests/images/wa47jr.jpg', 'Main', 1),
(9, 'image', '/uploads/mic-tests/images/lewitt.jpg', 'Main', 1),
(10, 'image', '/uploads/mic-tests/images/sm58.jpg', 'Main', 1)
ON DUPLICATE KEY UPDATE file_path = file_path;
