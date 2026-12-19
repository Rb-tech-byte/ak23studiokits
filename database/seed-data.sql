-- ============================================================================
-- SONICMARKET DEMO DATA (MySQL Version)
-- Sample data for testing and demonstration
-- ============================================================================

SET FOREIGN_KEY_CHECKS = 0;
SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET time_zone = "+00:00";

-- ============================================================================
-- 1. INSERT DEMO USERS
-- ============================================================================

INSERT INTO users (id, email, full_name, avatar_url, google_id, country, city, preferred_language, preferred_currency, is_creator, is_verified, created_at) VALUES
('11111111-1111-1111-1111-111111111111', 'sonic.wave@example.com', 'Sonic Wave', 'https://images.unsplash.com/photo-1535713875002-d1d0cf377fde?w=400', 'google_sonic_wave', 'Tanzania', 'Dar es Salaam', 'sw', 'TZS', 1, 1, '2025-01-15 10:00:00'),
('22222222-2222-2222-2222-222222222222', 'beatforge@example.com', 'BeatForge Studios', 'https://images.unsplash.com/photo-1599566150163-29194dcaad36?w=400', 'google_beatforge', 'Tanzania', 'Arusha', 'sw', 'TZS', 1, 1, '2025-01-20 11:00:00'),
('33333333-3333-3333-3333-333333333333', 'luna.synthesis@example.com', 'Luna Synthesis', 'https://images.unsplash.com/photo-1494790108377-be9c29b29330?w=400', 'google_luna', 'Tanzania', 'Dodoma', 'en', 'USD', 1, 1, '2025-01-25 12:00:00'),
('44444444-4444-4444-4444-444444444444', 'alex.producer@example.com', 'Alex Producer', 'https://images.unsplash.com/photo-1507003211169-0a1dd7228f2d?w=400', 'google_alex', 'Tanzania', 'Mwanza', 'sw', 'TZS', 0, 1, '2025-02-01 09:00:00'),
('55555555-5555-5555-5555-555555555555', 'sarah.music@example.com', 'Sarah Music', 'https://images.unsplash.com/photo-1438761681033-6461ffad8d80?w=400', 'google_sarah', 'Tanzania', 'Zanzibar', 'sw', 'TZS', 0, 1, '2025-02-02 10:00:00'),
('66666666-6666-6666-6666-666666666666', 'mike.beats@example.com', 'Mike Beats', 'https://images.unsplash.com/photo-1500648767791-00dcc994a43e?w=400', 'google_mike', 'Tanzania', 'Mbeya', 'en', 'USD', 0, 1, '2025-02-03 11:00:00');


-- ============================================================================
-- 2. INSERT CREATORS
-- ============================================================================

INSERT INTO creators (id, user_id, display_name, bio, cover_image_url, followers_count, products_count, total_sales, total_revenue, instagram_handle, twitter_handle, youtube_channel, website_url, is_verified) VALUES
('c1111111-1111-1111-1111-111111111111', '11111111-1111-1111-1111-111111111111', 'Sonic Wave', 'Electronic music producer and sound designer with 10+ years of experience creating cutting-edge presets and samples.', 'https://images.unsplash.com/photo-1571330735066-03aaa9429d89?w=1200', 12500, 24, 5678, 234567.50, '@sonicwave', '@sonicwave', 'SonicWaveMusic', NULL, 1),
('c2222222-2222-2222-2222-222222222222', '22222222-2222-2222-2222-222222222222', 'BeatForge Studios', 'Professional beat maker and producer specializing in hip-hop, trap, and lo-fi beats.', 'https://images.unsplash.com/photo-1598653222000-6b7b7a552625?w=1200', 8300, 18, 3456, 145678.90, '@beatforge', NULL, NULL, 'beatforge.studio', 1),
('c3333333-3333-3333-3333-333333333333', '33333333-3333-3333-3333-333333333333', 'Luna Synthesis', 'Ambient and cinematic sound designer creating ethereal soundscapes and textures.', 'https://images.unsplash.com/photo-1511379938547-c1f69419868d?w=1200', 15200, 32, 7890, 345678.00, '@lunasynthesis', '@lunasynthesis', 'LunaSynthesis', 'lunasynthesis.com', 1);


-- ============================================================================
-- 3. INSERT CATEGORIES & SUBCATEGORIES
-- ============================================================================

INSERT INTO categories (id, name, slug, description, icon_name, display_order, is_active) VALUES
('preset', 'Presets', 'presets', 'Synthesizer presets for various plugins', 'Music', 1, 1),
('sample-pack', 'Sample Packs', 'sample-packs', 'High-quality audio samples and loops', 'Disc', 2, 1),
('course', 'Courses', 'courses', 'Educational content for music production', 'GraduationCap', 3, 1),
('plugin', 'Plugins', 'plugins', 'VST/AU/AAX plugins and instruments', 'Plug', 4, 1),
('software', 'Software', 'software', 'Digital audio workstations and music software', 'Monitor', 5, 1);

INSERT INTO subcategories (id, category_id, name, slug, display_order, is_active) VALUES
-- Preset subcategories
('serum', 'preset', 'Serum', 'serum', 1, 1),
('massive', 'preset', 'Massive X', 'massive-x', 2, 1),
('vital', 'preset', 'Vital', 'vital', 3, 1),
('sylenth1', 'preset', 'Sylenth1', 'sylenth1', 4, 1),
('omnisphere', 'preset', 'Omnisphere', 'omnisphere', 5, 1),
('other-presets', 'preset', 'Other', 'other', 6, 1),
-- Sample pack subcategories
('drums', 'sample-pack', 'Drums', 'drums', 1, 1),
('vocals', 'sample-pack', 'Vocals', 'vocals', 2, 1),
('loops', 'sample-pack', 'Loops', 'loops', 3, 1),
('one-shots', 'sample-pack', 'One-Shots', 'one-shots', 4, 1),
('fx', 'sample-pack', 'FX & Foley', 'fx-foley', 5, 1),
('midi', 'sample-pack', 'MIDI', 'midi', 6, 1),
-- Course subcategories
('production', 'course', 'Production', 'production', 1, 1),
('mixing', 'course', 'Mixing', 'mixing', 2, 1),
('mastering', 'course', 'Mastering', 'mastering', 3, 1),
('sound-design', 'course', 'Sound Design', 'sound-design', 4, 1),
('music-theory', 'course', 'Music Theory', 'music-theory', 5, 1),
('business', 'course', 'Music Business', 'music-business', 6, 1),
-- Plugin subcategories
('synths', 'plugin', 'Synthesizers', 'synthesizers', 1, 1),
('effects', 'plugin', 'Effects', 'effects', 2, 1),
('mixing-tools', 'plugin', 'Mixing Tools', 'mixing-tools', 3, 1),
('mastering-tools', 'plugin', 'Mastering Tools', 'mastering-tools', 4, 1),
('samplers', 'plugin', 'Samplers', 'samplers', 5, 1),
('utilities', 'plugin', 'Utilities', 'utilities', 6, 1),
-- Software subcategories
('daws', 'software', 'DAWs', 'daws', 1, 1),
('notation', 'software', 'Notation', 'notation', 2, 1),
('audio-editors', 'software', 'Audio Editors', 'audio-editors', 3, 1),
('utilities-software', 'software', 'Utilities', 'utilities', 4, 1);


-- ============================================================================
-- 4. INSERT TAGS
-- ============================================================================

INSERT INTO tags (id, name, slug, usage_count) VALUES
('t0000001', 'Serum', 'serum', 150),
('t0000002', 'Future Bass', 'future-bass', 89),
('t0000003', 'EDM', 'edm', 234),
('t0000004', 'Presets', 'presets', 456),
('t0000005', 'Lo-Fi', 'lo-fi', 178),
('t0000006', 'Hip Hop', 'hip-hop', 267),
('t0000007', 'Samples', 'samples', 345),
('t0000008', 'Loops', 'loops', 289),
('t0000009', 'Course', 'course', 123),
('t0000010', 'Production', 'production', 198),
('t0000011', 'Mixing', 'mixing', 167),
('t0000012', 'Mastering', 'mastering', 134),
('t0000013', 'Cinematic', 'cinematic', 98),
('t0000014', 'Ambient', 'ambient', 145),
('t0000015', 'Sound Design', 'sound-design', 176),
('t0000016', 'Film', 'film', 87),
('t0000017', 'Trap', 'trap', 223),
('t0000018', 'Drums', 'drums', 312),
('t0000019', '808', '808', 267),
('t0000020', 'Plugin', 'plugin', 189),
('t0000021', 'VST', 'vst', 234),
('t0000022', 'EQ', 'eq', 145),
('t0000023', 'Vocals', 'vocals', 198),
('t0000024', 'Recording', 'recording', 123),
('t0000025', 'Analog', 'analog', 156),
('t0000026', 'Synth', 'synth', 289),
('t0000027', 'Vintage', 'vintage', 134),
('t0000028', 'Vital', 'vital', 98),
('t0000029', 'Electronic', 'electronic', 267),
('t0000030', 'Acapella', 'acapella', 87),
('t0000031', 'Singing', 'singing', 76),
('t0000032', 'MIDI', 'midi', 198),
('t0000033', 'Chords', 'chords', 145),
('t0000034', 'Progressions', 'progressions', 112),
('t0000035', 'Melodies', 'melodies', 134),
('t0000036', 'Audio Engineering', 'audio-engineering', 156),
('t0000037', 'Reverb', 'reverb', 123),
('t0000038', 'Effects', 'effects', 189),
('t0000039', 'Wavetable', 'wavetable', 98),
('t0000040', 'Synthesizer', 'synthesizer', 178);


-- ============================================================================
-- 5. INSERT PRODUCTS
-- ============================================================================

INSERT INTO products (id, name, slug, category_id, subcategory_id, creator_id, price_usd, price_tzs, description, full_description, image_url, audio_preview_url, rating_average, rating_count, reviews_count, sales_count, views_count, is_featured, is_active, published_at) VALUES
('p0000001', 'Future Bass Essentials', 'future-bass-essentials', 'preset', 'serum', 'c1111111-1111-1111-1111-111111111111', 49.99, 116475.00, 'Professional Serum presets for modern future bass production', 'Unlock your creative potential with 150+ professionally crafted Serum presets designed specifically for future bass, melodic dubstep, and electronic pop. Each preset is carefully designed and categorized for easy workflow integration.', 'https://images.unsplash.com/photo-1598488035139-bdbb2231ce04?w=800', 'preview1.mp3', 4.8, 234, 234, 1567, 8934, 1, 1, '2026-01-15 10:00:00'),

('p0000002', 'Lo-Fi Hip Hop Bundle', 'lo-fi-hip-hop-bundle', 'sample-pack', 'loops', 'c2222222-2222-2222-2222-222222222222', 39.99, 93177.00, '500+ lo-fi samples, loops, and one-shots for chill beats', 'Create authentic lo-fi hip hop beats with this comprehensive collection of dusty samples, warm vinyl loops, jazz chords, and crunchy drums. Perfect for beatmakers and producers.', 'https://images.unsplash.com/photo-1493225457124-a3eb161ffa5f?w=800', 'preview2.mp3', 4.9, 567, 567, 2345, 12456, 1, 1, '2026-01-16 11:00:00'),

('p0000003', 'Music Production Masterclass', 'music-production-masterclass', 'course', 'production', 'c1111111-1111-1111-1111-111111111111', 149.99, 349477.50, 'Complete course from beginner to professional producer', 'Master the art of music production with this comprehensive 40-hour course covering everything from DAW basics to advanced mixing and mastering techniques. Includes project files and lifetime access.', 'https://images.unsplash.com/photo-1519389950473-47ba0277781c?w=800', NULL, 4.9, 892, 892, 3456, 15678, 1, 1, '2026-01-17 12:00:00'),

('p0000004', 'Cinematic Soundscapes', 'cinematic-soundscapes', 'sample-pack', 'fx', 'c3333333-3333-3333-3333-333333333333', 79.99, 186377.50, 'Ethereal pads, textures, and atmospheres for film scoring', 'Professional cinematic sound design collection featuring lush pads, evolving textures, and atmospheric elements perfect for film, game, and ambient music production.', 'https://images.unsplash.com/photo-1514320291840-2e0a9bf2a9ae?w=800', 'preview4.mp3', 5.0, 178, 178, 1234, 6789, 1, 1, '2026-01-18 13:00:00'),

('p0000005', 'Trap Drums Vol. 3', 'trap-drums-vol-3', 'sample-pack', 'drums', 'c2222222-2222-2222-2222-222222222222', 29.99, 69877.50, 'Hard-hitting 808s, snares, and hi-hats for modern trap', 'Elevate your trap productions with this collection of punchy drums, booming 808s, and crispy hi-hats. All sounds are carefully processed and ready to use.', 'https://images.unsplash.com/photo-1571330735066-03aaa9429d89?w=800', 'preview5.mp3', 4.7, 445, 445, 2890, 11234, 1, 1, '2026-01-19 14:00:00'),

('p0000006', 'ProMix VST Plugin', 'promix-vst-plugin', 'plugin', 'mixing-tools', 'c1111111-1111-1111-1111-111111111111', 199.99, 466477.50, 'Professional mixing suite with EQ, compression, and saturation', 'Complete mixing solution combining precise EQ, transparent compression, and analog-style saturation in one powerful plugin. Compatible with all major DAWs.', 'https://images.unsplash.com/photo-1487180144351-b8472da7d491?w=800', NULL, 4.8, 312, 312, 1678, 7890, 0, 1, '2026-01-20 15:00:00'),

('p0000007', 'Vocal Production Guide', 'vocal-production-guide', 'course', 'sound-design', 'c3333333-3333-3333-3333-333333333333', 79.99, 186377.50, 'Master vocal recording, editing, and mixing techniques', 'Learn professional vocal production from recording to final mix. Covers microphone techniques, tuning, timing, effects processing, and creative techniques.', 'https://images.unsplash.com/photo-1590602847861-f357a9332bbc?w=800', NULL, 4.9, 521, 521, 2345, 10567, 0, 1, '2026-01-21 16:00:00'),

('p0000008', 'Analog Synth Emulation', 'analog-synth-emulation', 'preset', 'massive', 'c1111111-1111-1111-1111-111111111111', 59.99, 139777.50, 'Vintage synth sounds for Massive X and Serum', 'Recreate classic analog synthesizer sounds with this collection of meticulously crafted presets for Massive X and Serum. Perfect for synthwave, retro, and modern productions.', 'https://images.unsplash.com/photo-1563330232-57114bb0823c?w=800', 'preview8.mp3', 4.6, 267, 267, 1456, 6789, 0, 1, '2026-01-22 17:00:00'),

('p0000009', 'Vital EDM Presets', 'vital-edm-presets', 'preset', 'vital', 'c1111111-1111-1111-1111-111111111111', 34.99, 81527.50, 'Modern EDM presets for Vital synthesizer', 'High-quality presets designed specifically for Vital, featuring leads, pads, basses, and plucks perfect for electronic dance music.', 'https://images.unsplash.com/photo-1511379938547-c1f69419868d?w=800', 'preview9.mp3', 4.8, 189, 189, 1789, 8234, 0, 1, '2026-01-23 18:00:00'),

('p0000010', 'Vocal Acapella Pack', 'vocal-acapella-pack', 'sample-pack', 'vocals', 'c3333333-3333-3333-3333-333333333333', 49.99, 116475.00, 'Professional vocal samples and acapellas', 'High-quality vocal samples featuring male and female vocals, harmonies, ad-libs, and phrases perfect for any genre.', 'https://images.unsplash.com/photo-1598488035139-bdbb2231ce04?w=800', 'preview10.mp3', 4.9, 423, 423, 2134, 9876, 0, 1, '2026-01-24 19:00:00'),

('p0000011', 'MIDI Chord Progressions', 'midi-chord-progressions', 'sample-pack', 'midi', 'c2222222-2222-2222-2222-222222222222', 24.99, 58227.50, '500+ inspiring MIDI chord progressions', 'A comprehensive collection of MIDI chord progressions across various genres and moods, perfect for sparking creativity.', 'https://images.unsplash.com/photo-1487180144351-b8472da7d491?w=800', NULL, 4.7, 312, 312, 1890, 7654, 0, 1, '2026-01-25 20:00:00'),

('p0000012', 'Advanced Mixing Masterclass', 'advanced-mixing-masterclass', 'course', 'mixing', 'c1111111-1111-1111-1111-111111111111', 99.99, 232977.50, 'Professional mixing techniques from industry experts', 'Take your mixes to the next level with advanced techniques covering EQ, compression, spatial effects, automation, and more.', 'https://images.unsplash.com/photo-1598653222000-6b7b7a552625?w=800', NULL, 4.9, 678, 678, 2789, 11234, 0, 1, '2026-01-26 21:00:00'),

('p0000013', 'Mastering Essentials', 'mastering-essentials', 'course', 'mastering', 'c3333333-3333-3333-3333-333333333333', 89.99, 209677.50, 'Complete guide to professional mastering', 'Learn the art of mastering with comprehensive lessons on loudness, dynamics, EQ, limiting, and more.', 'https://images.unsplash.com/photo-1519389950473-47ba0277781c?w=800', NULL, 4.8, 445, 445, 1678, 8345, 0, 1, '2026-01-27 22:00:00'),

('p0000014', 'Reverb Master Pro', 'reverb-master-pro', 'plugin', 'effects', 'c1111111-1111-1111-1111-111111111111', 149.99, 349477.50, 'Premium reverb plugin with algorithmic and convolution modes', 'Professional reverb plugin featuring both algorithmic and convolution reverb with extensive customization options.', 'https://images.unsplash.com/photo-1571330735066-03aaa9429d89?w=800', NULL, 4.8, 234, 234, 1456, 6789, 0, 1, '2026-01-28 23:00:00'),

('p0000015', 'WaveShaper Synth', 'waveshaper-synth', 'plugin', 'synths', 'c1111111-1111-1111-1111-111111111111', 179.99, 419377.50, 'Powerful wavetable synthesizer plugin', 'Advanced wavetable synthesizer with extensive modulation capabilities, effects, and a massive preset library.', 'https://images.unsplash.com/photo-1563330232-57114bb0823c?w=800', NULL, 4.9, 567, 567, 2345, 10234, 0, 1, '2026-01-29 10:00:00');


-- ============================================================================
-- 6. INSERT PRODUCT TAGS
-- ============================================================================

INSERT INTO product_tags (product_id, tag_id) VALUES
-- Future Bass Essentials
('p0000001', 't0000001'), ('p0000001', 't0000002'), ('p0000001', 't0000003'), ('p0000001', 't0000004'),
-- Lo-Fi Hip Hop Bundle
('p0000002', 't0000005'), ('p0000002', 't0000006'), ('p0000002', 't0000007'), ('p0000002', 't0000008'),
-- Music Production Masterclass
('p0000003', 't0000009'), ('p0000003', 't0000010'), ('p0000003', 't0000011'), ('p0000003', 't0000012'),
-- Cinematic Soundscapes
('p0000004', 't0000013'), ('p0000004', 't0000014'), ('p0000004', 't0000015'), ('p0000004', 't0000016'),
-- Trap Drums Vol. 3
('p0000005', 't0000017'), ('p0000005', 't0000018'), ('p0000005', 't0000019'), ('p0000005', 't0000006'),
-- ProMix VST Plugin
('p0000006', 't0000020'), ('p0000006', 't0000021'), ('p0000006', 't0000011'), ('p0000006', 't0000022'),
-- Vocal Production Guide
('p0000007', 't0000009'), ('p0000007', 't0000023'), ('p0000007', 't0000011'), ('p0000007', 't0000024'),
-- Analog Synth Emulation
('p0000008', 't0000025'), ('p0000008', 't0000026'), ('p0000008', 't0000004'), ('p0000008', 't0000027'),
-- Vital EDM Presets
('p0000009', 't0000028'), ('p0000009', 't0000003'), ('p0000009', 't0000004'), ('p0000009', 't0000029'),
-- Vocal Acapella Pack
('p0000010', 't0000023'), ('p0000010', 't0000030'), ('p0000010', 't0000007'), ('p0000010', 't0000031'),
-- MIDI Chord Progressions
('p0000011', 't0000032'), ('p0000011', 't0000033'), ('p0000011', 't0000034'), ('p0000011', 't0000035'),
-- Advanced Mixing Masterclass
('p0000012', 't0000009'), ('p0000012', 't0000011'), ('p0000012', 't0000036'), ('p0000012', 't0000010'),
-- Mastering Essentials
('p0000013', 't0000009'), ('p0000013', 't0000012'), ('p0000013', 't0000036'),
-- Reverb Master Pro
('p0000014', 't0000020'), ('p0000014', 't0000037'), ('p0000014', 't0000038'), ('p0000014', 't0000021'),
-- WaveShaper Synth
('p0000015', 't0000020'), ('p0000015', 't0000040'), ('p0000015', 't0000039'), ('p0000015', 't0000021');


-- ============================================================================
-- 7. INSERT PRODUCT FEATURES
-- ============================================================================

-- Future Bass Essentials
INSERT INTO product_features (product_id, feature_text, display_order) VALUES
('p0000001', '150+ Serum Presets', 1),
('p0000001', 'MIDI Files Included', 2),
('p0000001', 'Organized by Category', 3),
('p0000001', 'Royalty-Free', 4);

-- Lo-Fi Hip Hop Bundle
INSERT INTO product_features (product_id, feature_text, display_order) VALUES
('p0000002', '500+ Samples', 1),
('p0000002', 'WAV & MIDI Files', 2),
('p0000002', 'Key & BPM Labeled', 3),
('p0000002', '100% Royalty-Free', 4);

-- Music Production Masterclass
INSERT INTO product_features (product_id, feature_text, display_order) VALUES
('p0000003', '40+ Hours Content', 1),
('p0000003', 'Project Files Included', 2),
('p0000003', 'Lifetime Access', 3),
('p0000003', 'Certificate of Completion', 4);

-- Cinematic Soundscapes
INSERT INTO product_features (product_id, feature_text, display_order) VALUES
('p0000004', '300+ Soundscapes', 1),
('p0000004', 'Multi-Format (WAV/AIFF)', 2),
('p0000004', 'Loopable', 3),
('p0000004', 'Royalty-Free', 4);

-- Trap Drums Vol. 3
INSERT INTO product_features (product_id, feature_text, display_order) VALUES
('p0000005', '200+ Drum Samples', 1),
('p0000005', 'WAV Format', 2),
('p0000005', 'Mix-Ready', 3),
('p0000005', 'Royalty-Free', 4);

-- ProMix VST Plugin
INSERT INTO product_features (product_id, feature_text, display_order) VALUES
('p0000006', 'VST/AU/AAX', 1),
('p0000006', 'Low CPU Usage', 2),
('p0000006', 'Preset Library', 3),
('p0000006', 'Free Updates', 4);

-- Vocal Production Guide
INSERT INTO product_features (product_id, feature_text, display_order) VALUES
('p0000007', '15+ Hours Content', 1),
('p0000007', 'Project Files', 2),
('p0000007', 'Vocal Presets', 3),
('p0000007', 'Lifetime Access', 4);

-- Analog Synth Emulation
INSERT INTO product_features (product_id, feature_text, display_order) VALUES
('p0000008', '200+ Presets', 1),
('p0000008', 'Massive X & Serum', 2),
('p0000008', 'Categorized', 3),
('p0000008', 'Royalty-Free', 4);

-- Vital EDM Presets
INSERT INTO product_features (product_id, feature_text, display_order) VALUES
('p0000009', '120+ Vital Presets', 1),
('p0000009', 'Categorized', 2),
('p0000009', 'MIDI Examples', 3),
('p0000009', 'Royalty-Free', 4);

-- Vocal Acapella Pack
INSERT INTO product_features (product_id, feature_text, display_order) VALUES
('p0000010', '250+ Vocal Samples', 1),
('p0000010', 'Dry & Processed', 2),
('p0000010', 'Multi-Format', 3),
('p0000010', 'Royalty-Free', 4);

-- MIDI Chord Progressions
INSERT INTO product_features (product_id, feature_text, display_order) VALUES
('p0000011', '500+ MIDI Files', 1),
('p0000011', 'Key Labeled', 2),
('p0000011', 'Genre Organized', 3),
('p0000011', 'Royalty-Free', 4);

-- Advanced Mixing Masterclass
INSERT INTO product_features (product_id, feature_text, display_order) VALUES
('p0000012', '25+ Hours Content', 1),
('p0000012', 'Mix Templates', 2),
('p0000012', 'Project Files', 3),
('p0000012', 'Certificate', 4);

-- Mastering Essentials
INSERT INTO product_features (product_id, feature_text, display_order) VALUES
('p0000013', '20+ Hours Content', 1),
('p0000013', 'Mastering Chain Templates', 2),
('p0000013', 'Reference Tracks', 3),
('p0000013', 'Certificate', 4);

-- Reverb Master Pro
INSERT INTO product_features (product_id, feature_text, display_order) VALUES
('p0000014', 'VST/AU/AAX', 1),
('p0000014', 'IR Library Included', 2),
('p0000014', '200+ Presets', 3),
('p0000014', 'Low CPU', 4);

-- WaveShaper Synth
INSERT INTO product_features (product_id, feature_text, display_order) VALUES
('p0000015', 'VST/AU/AAX', 1),
('p0000015', '500+ Wavetables', 2),
('p0000015', '300+ Presets', 3),
('p0000015', 'MPE Support', 4);


-- ============================================================================
-- 8. INSERT REVIEWS
-- ============================================================================

INSERT INTO reviews (id, product_id, user_id, rating, comment, is_verified_purchase, helpful_count, created_at) VALUES
('r0000001', 'p0000001', '44444444-4444-4444-4444-444444444444', 5, 'These presets are incredible! Instant inspiration and they sound professional right out of the box.', 1, 45, '2026-02-01 10:00:00'),
('r0000002', 'p0000001', '55555555-5555-5555-5555-555555555555', 5, 'Best investment for my production workflow. The quality is outstanding.', 1, 32, '2026-01-28 11:00:00'),
('r0000003', 'p0000001', '66666666-6666-6666-6666-666666666666', 4, 'Great presets, wish there were more bass sounds but overall very happy!', 1, 18, '2026-01-25 12:00:00'),
('r0000004', 'p0000002', '44444444-4444-4444-4444-444444444444', 5, 'Perfect for lo-fi production. The vinyl crackle and warmth are authentic.', 1, 56, '2026-02-02 13:00:00'),
('r0000005', 'p0000002', '66666666-6666-6666-6666-666666666666', 5, 'These samples have that authentic dusty sound I was looking for!', 1, 41, '2026-01-30 14:00:00'),
('r0000006', 'p0000003', '55555555-5555-5555-5555-555555555555', 5, 'Changed my entire approach to production. Worth every penny!', 1, 78, '2026-02-03 15:00:00'),
('r0000007', 'p0000003', '44444444-4444-4444-4444-444444444444', 5, 'The most comprehensive production course I have taken. Highly recommended.', 1, 65, '2026-01-29 16:00:00'),
('r0000008', 'p0000004', '66666666-6666-6666-6666-666666666666', 5, 'Absolutely stunning soundscapes. Perfect for my film scoring work.', 1, 34, '2026-02-04 17:00:00'),
('r0000009', 'p0000005', '55555555-5555-5555-5555-555555555555', 5, 'These 808s hit HARD! Exactly what I needed for my trap beats.', 1, 52, '2026-02-05 18:00:00'),
('r0000010', 'p0000005', '44444444-4444-4444-4444-444444444444', 4, 'Great drum collection, very punchy and mix-ready.', 1, 28, '2026-02-01 19:00:00');


-- ============================================================================
-- 9. INSERT DEMO ORDERS
-- ============================================================================

INSERT INTO orders (id, order_number, user_id, subtotal_usd, subtotal_tzs, total_usd, total_tzs, currency, payment_method, payment_status, payment_provider, payment_transaction_id, billing_full_name, billing_email, billing_country, billing_city, created_at, completed_at) VALUES
('o0000001', 'ORD-2026-0001', '44444444-4444-4444-4444-444444444444', 99.98, 232977.00, 99.98, 232977.00, 'TZS', 'mobile_money', 'completed', 'mpesa', 'MPESA123456789', 'Alex Producer', 'alex.producer@example.com', 'Tanzania', 'Mwanza', '2026-02-01 09:00:00', '2026-02-01 09:15:00'),
('o0000002', 'ORD-2026-0002', '55555555-5555-5555-5555-555555555555', 189.98, 442927.00, 189.98, 442927.00, 'TZS', 'card', 'completed', 'stripe', 'pi_1234567890', 'Sarah Music', 'sarah.music@example.com', 'Tanzania', 'Zanzibar', '2026-02-02 10:00:00', '2026-02-02 10:20:00'),
('o0000003', 'ORD-2026-0003', '66666666-6666-6666-6666-666666666666', 119.98, 279627.00, 119.98, 279627.00, 'USD', 'card', 'completed', 'stripe', 'pi_0987654321', 'Mike Beats', 'mike.beats@example.com', 'Tanzania', 'Mbeya', '2026-02-03 11:00:00', '2026-02-03 11:25:00');

INSERT INTO order_items (order_id, product_id, product_name, product_price_usd, product_price_tzs, quantity, subtotal_usd, subtotal_tzs) VALUES
-- Order 1
('o0000001', 'p0000001', 'Future Bass Essentials', 49.99, 116475.00, 1, 49.99, 116475.00),
('o0000001', 'p0000002', 'Lo-Fi Hip Hop Bundle', 39.99, 93177.00, 1, 39.99, 93177.00),
-- Order 2
('o0000002', 'p0000003', 'Music Production Masterclass', 149.99, 349477.50, 1, 149.99, 349477.50),
('o0000002', 'p0000005', 'Trap Drums Vol. 3', 29.99, 69877.50, 1, 29.99, 69877.50),
-- Order 3
('o0000003', 'p0000004', 'Cinematic Soundscapes', 79.99, 186377.50, 1, 79.99, 186377.50),
('o0000003', 'p0000005', 'Trap Drums Vol. 3', 29.99, 69877.50, 1, 29.99, 69877.50);


-- ============================================================================
-- 10. INSERT USER LIBRARY
-- ============================================================================

INSERT INTO user_library (user_id, product_id, order_id, download_count, last_downloaded_at, purchased_at) VALUES
('44444444-4444-4444-4444-444444444444', 'p0000001', 'o0000001', 3, '2026-02-10 15:30:00', '2026-02-01 09:15:00'),
('44444444-4444-4444-4444-444444444444', 'p0000002', 'o0000001', 2, '2026-02-09 14:20:00', '2026-02-01 09:15:00'),
('55555555-5555-5555-5555-555555555555', 'p0000003', 'o0000002', 1, '2026-02-08 16:45:00', '2026-02-02 10:20:00'),
('55555555-5555-5555-5555-555555555555', 'p0000005', 'o0000002', 4, '2026-02-11 10:15:00', '2026-02-02 10:20:00'),
('66666666-6666-6666-6666-666666666666', 'p0000004', 'o0000003', 2, '2026-02-07 12:30:00', '2026-02-03 11:25:00'),
('66666666-6666-6666-6666-666666666666', 'p0000005', 'o0000003', 1, '2026-02-06 18:00:00', '2026-02-03 11:25:00');


-- ============================================================================
-- 11. INSERT FAVORITES
-- ============================================================================

INSERT INTO favorites (user_id, product_id, created_at) VALUES
('44444444-4444-4444-4444-444444444444', 'p0000006', '2026-02-04 10:00:00'),
('44444444-4444-4444-4444-444444444444', 'p0000007', '2026-02-05 11:00:00'),
('44444444-4444-4444-4444-444444444444', 'p0000008', '2026-02-06 12:00:00'),
('55555555-5555-5555-5555-555555555555', 'p0000001', '2026-02-07 13:00:00'),
('55555555-5555-5555-5555-555555555555', 'p0000010', '2026-02-08 14:00:00'),
('66666666-6666-6666-6666-666666666666', 'p0000003', '2026-02-09 15:00:00'),
('66666666-6666-6666-6666-666666666666', 'p0000012', '2026-02-10 16:00:00');


-- ============================================================================
-- 12. INSERT CREATOR FOLLOWERS
-- ============================================================================

INSERT INTO creator_followers (creator_id, follower_user_id, created_at) VALUES
('c1111111-1111-1111-1111-111111111111', '44444444-4444-4444-4444-444444444444', '2026-01-20 10:00:00'),
('c1111111-1111-1111-1111-111111111111', '55555555-5555-5555-5555-555555555555', '2026-01-21 11:00:00'),
('c1111111-1111-1111-1111-111111111111', '66666666-6666-6666-6666-666666666666', '2026-01-22 12:00:00'),
('c2222222-2222-2222-2222-222222222222', '44444444-4444-4444-4444-444444444444', '2026-01-23 13:00:00'),
('c2222222-2222-2222-2222-222222222222', '66666666-6666-6666-6666-666666666666', '2026-01-24 14:00:00'),
('c3333333-3333-3333-3333-333333333333', '55555555-5555-5555-5555-555555555555', '2026-01-25 15:00:00'),
('c3333333-3333-3333-3333-333333333333', '66666666-6666-6666-6666-666666666666', '2026-01-26 16:00:00');


-- ============================================================================
-- 13. INSERT DISCOUNT CODES
-- ============================================================================

INSERT INTO discount_codes (code, description, discount_type, discount_value, min_purchase_usd, max_discount_usd, usage_limit, valid_from, valid_until, is_active) VALUES
('WELCOME10', '10% off for new customers', 'percentage', 10.00, 20.00, 50.00, 1000, '2026-01-01 00:00:00', '2026-12-31 23:59:59', 1),
('NEWYEAR2026', 'New Year Special - 20% off', 'percentage', 20.00, 50.00, 100.00, 500, '2026-01-01 00:00:00', '2026-01-31 23:59:59', 1),
('FLASH50', '$50 off on orders over $200', 'fixed_amount', 50.00, 200.00, 50.00, 200, '2026-02-01 00:00:00', '2026-02-28 23:59:59', 1),
('PRODUCER15', '15% off for producers', 'percentage', 15.00, 30.00, 75.00, 750, '2026-01-01 00:00:00', '2026-12-31 23:59:59', 1);


-- ============================================================================
-- 14. INSERT SAMPLE OFFERS
-- ============================================================================

INSERT INTO offers (id, name, badge_label, ends_at, banner_text) VALUES
('off-demo-001', 'Weekend Studio Deals', 'Limited Offer', DATE_ADD(NOW(), INTERVAL 7 DAY), 'Hot picks at special prices for this week only');

INSERT INTO offer_items (offer_id, product_id, discount_price_usd, discount_price_tzs) VALUES
('off-demo-001', 'p0000001', 39.99, 93177.00),
('off-demo-001', 'p0000002', 29.99, 69877.50),
('off-demo-001', 'p0000005', 19.99, 46577.50);


-- ============================================================================
-- VERIFY DATA INSERTION
-- ============================================================================

-- Check counts
SELECT 'Users' as table_name, COUNT(*) as count FROM users
UNION ALL
SELECT 'Creators', COUNT(*) FROM creators
UNION ALL
SELECT 'Categories', COUNT(*) FROM categories
UNION ALL
SELECT 'Subcategories', COUNT(*) FROM subcategories
UNION ALL
SELECT 'Products', COUNT(*) FROM products
UNION ALL
SELECT 'Tags', COUNT(*) FROM tags
UNION ALL
SELECT 'Product Tags', COUNT(*) FROM product_tags
UNION ALL
SELECT 'Product Features', COUNT(*) FROM product_features
UNION ALL
SELECT 'Reviews', COUNT(*) FROM reviews
UNION ALL
SELECT 'Orders', COUNT(*) FROM orders
UNION ALL
SELECT 'Order Items', COUNT(*) FROM order_items
UNION ALL
SELECT 'User Library', COUNT(*) FROM user_library
UNION ALL
SELECT 'Favorites', COUNT(*) FROM favorites
UNION ALL
SELECT 'Creator Followers', COUNT(*) FROM creator_followers
UNION ALL
SELECT 'Discount Codes', COUNT(*) FROM discount_codes
UNION ALL
SELECT 'Offers', COUNT(*) FROM offers
UNION ALL
SELECT 'Offer Items', COUNT(*) FROM offer_items;

SET FOREIGN_KEY_CHECKS = 1;
