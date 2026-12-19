import { Bundle } from '../types/bundle';
import { mockProducts } from './mock-data';

export const mockBundles: Bundle[] = [
  {
    id: 'bundle-1',
    name: 'Complete Studio Bundle',
    slug: 'complete-studio-bundle',
    description: 'Everything you need for a professional recording studio',
    long_description: 'Transform your space into a world-class recording studio with our Complete Studio Bundle. This comprehensive package includes premium microphones, studio monitors, audio interface, headphones, and acoustic treatment. Perfect for professional producers and engineers who demand the best quality.',
    image_url: 'https://images.unsplash.com/photo-1598488035139-bdbb2231ce04?crop=entropy&cs=tinysrgb&fit=max&fm=jpg&q=80&w=1200',
    video_url: 'https://www.youtube.com/embed/dQw4w9WgXcQ',
    gallery_images: [
      'https://images.unsplash.com/photo-1598488035139-bdbb2231ce04?crop=entropy&cs=tinysrgb&fit=max&fm=jpg&q=80&w=800',
      'https://images.unsplash.com/photo-1519508234439-4f23643125c1?crop=entropy&cs=tinysrgb&fit=max&fm=jpg&q=80&w=800',
      'https://images.unsplash.com/photo-1598653222000-6b7b7a552625?crop=entropy&cs=tinysrgb&fit=max&fm=jpg&q=80&w=800',
      'https://images.unsplash.com/photo-1614807536394-cd67bd4a634b?crop=entropy&cs=tinysrgb&fit=max&fm=jpg&q=80&w=800',
      'https://images.unsplash.com/photo-1487180144351-b8472da7d491?crop=entropy&cs=tinysrgb&fit=max&fm=jpg&q=80&w=800',
    ],
    products: [
      mockProducts[0], // Shure SM7B
      mockProducts[2], // KRK Rokit 5 G4
      mockProducts[4], // Focusrite Scarlett 2i2
      mockProducts[6], // Audio-Technica ATH-M50x
      mockProducts[8], // Auralex Acoustics
    ],
    original_price: 2799000,
    bundle_price: 2380000,
    discount_percentage: 15,
    category: 'complete',
    in_stock: true,
    is_active: true,
  },
  {
    id: 'bundle-2',
    name: 'Starter Studio Bundle',
    slug: 'starter-studio-bundle',
    description: 'Perfect starter pack for beginner music producers',
    long_description: 'Begin your music production journey with our carefully curated Starter Studio Bundle. This affordable package includes essential equipment to get you recording and producing music right away. Ideal for beginners who want quality gear without breaking the bank.',
    image_url: 'https://images.unsplash.com/photo-1519508234439-4f23643125c1?crop=entropy&cs=tinysrgb&fit=max&fm=jpg&q=80&w=1200',
    video_url: 'https://www.youtube.com/embed/dQw4w9WgXcQ',
    gallery_images: [
      'https://images.unsplash.com/photo-1519508234439-4f23643125c1?crop=entropy&cs=tinysrgb&fit=max&fm=jpg&q=80&w=800',
      'https://images.unsplash.com/photo-1598488035139-bdbb2231ce04?crop=entropy&cs=tinysrgb&fit=max&fm=jpg&q=80&w=800',
      'https://images.unsplash.com/photo-1487180144351-b8472da7d491?crop=entropy&cs=tinysrgb&fit=max&fm=jpg&q=80&w=800',
      'https://images.unsplash.com/photo-1614807536394-cd67bd4a634b?crop=entropy&cs=tinysrgb&fit=max&fm=jpg&q=80&w=800',
    ],
    products: [
      mockProducts[1], // Audio-Technica AT2020
      mockProducts[3], // Yamaha HS5
      mockProducts[4], // Focusrite Scarlett 2i2
      mockProducts[7], // Sony MDR-7506
    ],
    original_price: 1499000,
    bundle_price: 1199000,
    discount_percentage: 20,
    category: 'starter',
    in_stock: true,
    is_active: true,
  },
  {
    id: 'bundle-3',
    name: 'Ultimate Podcast Studio',
    slug: 'ultimate-podcast-studio',
    description: 'Professional podcast recording setup',
    long_description: 'Create broadcast-quality podcast content with our Ultimate Podcast Studio bundle. This package includes dynamic microphones perfect for voice, studio monitors for accurate playback, and an audio interface with multiple inputs for guest interviews. Everything you need to launch your podcast empire.',
    image_url: 'https://images.unsplash.com/photo-1590602847861-f357a9332bbc?crop=entropy&cs=tinysrgb&fit=max&fm=jpg&q=80&w=1200',
    video_url: 'https://www.youtube.com/embed/dQw4w9WgXcQ',
    gallery_images: [
      'https://images.unsplash.com/photo-1590602847861-f357a9332bbc?crop=entropy&cs=tinysrgb&fit=max&fm=jpg&q=80&w=800',
      'https://images.unsplash.com/photo-1478737270239-2f02b77fc618?crop=entropy&cs=tinysrgb&fit=max&fm=jpg&q=80&w=800',
      'https://images.unsplash.com/photo-1589903308904-1010c2294adc?crop=entropy&cs=tinysrgb&fit=max&fm=jpg&q=80&w=800',
      'https://images.unsplash.com/photo-1598488035139-bdbb2231ce04?crop=entropy&cs=tinysrgb&fit=max&fm=jpg&q=80&w=800',
    ],
    products: [
      mockProducts[0], // Shure SM7B (perfect for podcasting)
      mockProducts[4], // Focusrite Scarlett 2i2
      mockProducts[6], // Audio-Technica ATH-M50x
      mockProducts[10], // Rode Procaster (dynamic mic)
    ],
    original_price: 1899000,
    bundle_price: 1519000,
    discount_percentage: 20,
    category: 'podcast',
    in_stock: true,
    is_active: true,
  },
  {
    id: 'bundle-4',
    name: 'DJ Professional Set',
    slug: 'dj-professional-set',
    description: 'Complete DJ setup for live performances',
    long_description: 'Dominate the dance floor with our DJ Professional Set. This bundle includes powerful studio monitors for booth monitoring, professional headphones for cueing, and a MIDI controller for seamless mixing. Built for DJs who take their craft seriously.',
    image_url: 'https://images.unsplash.com/photo-1571330735066-03aaa9429d89?crop=entropy&cs=tinysrgb&fit=max&fm=jpg&q=80&w=1200',
    video_url: 'https://www.youtube.com/embed/dQw4w9WgXcQ',
    gallery_images: [
      'https://images.unsplash.com/photo-1571330735066-03aaa9429d89?crop=entropy&cs=tinysrgb&fit=max&fm=jpg&q=80&w=800',
      'https://images.unsplash.com/photo-1520523839897-bd0b52f945a0?crop=entropy&cs=tinysrgb&fit=max&fm=jpg&q=80&w=800',
      'https://images.unsplash.com/photo-1598488035139-bdbb2231ce04?crop=entropy&cs=tinysrgb&fit=max&fm=jpg&q=80&w=800',
      'https://images.unsplash.com/photo-1487180144351-b8472da7d491?crop=entropy&cs=tinysrgb&fit=max&fm=jpg&q=80&w=800',
    ],
    products: [
      mockProducts[2], // KRK Rokit 5 G4
      mockProducts[6], // Audio-Technica ATH-M50x
      mockProducts[11], // Akai MPK Mini
      mockProducts[4], // Focusrite Scarlett 2i2
    ],
    original_price: 1649000,
    bundle_price: 1319000,
    discount_percentage: 20,
    category: 'dj',
    in_stock: true,
    is_active: true,
  },
  {
    id: 'bundle-5',
    name: 'Voice Over Studio Bundle',
    slug: 'voice-over-studio-bundle',
    description: 'Professional voice recording setup',
    long_description: 'Deliver crystal-clear voice recordings with our Voice Over Studio Bundle. Featuring a top-tier condenser microphone, acoustic treatment for noise-free recording, and professional monitoring equipment. Perfect for voice actors, narrators, and commercial voice work.',
    image_url: 'https://images.unsplash.com/photo-1589903308904-1010c2294adc?crop=entropy&cs=tinysrgb&fit=max&fm=jpg&q=80&w=1200',
    video_url: 'https://www.youtube.com/embed/dQw4w9WgXcQ',
    gallery_images: [
      'https://images.unsplash.com/photo-1589903308904-1010c2294adc?crop=entropy&cs=tinysrgb&fit=max&fm=jpg&q=80&w=800',
      'https://images.unsplash.com/photo-1598488035139-bdbb2231ce04?crop=entropy&cs=tinysrgb&fit=max&fm=jpg&q=80&w=800',
      'https://images.unsplash.com/photo-1590602847861-f357a9332bbc?crop=entropy&cs=tinysrgb&fit=max&fm=jpg&q=80&w=800',
      'https://images.unsplash.com/photo-1487180144351-b8472da7d491?crop=entropy&cs=tinysrgb&fit=max&fm=jpg&q=80&w=800',
    ],
    products: [
      mockProducts[1], // Audio-Technica AT2020
      mockProducts[4], // Focusrite Scarlett 2i2
      mockProducts[7], // Sony MDR-7506
      mockProducts[8], // Auralex Acoustics
    ],
    original_price: 1199000,
    bundle_price: 959000,
    discount_percentage: 20,
    category: 'voiceover',
    in_stock: true,
    is_active: true,
  },
  {
    id: 'bundle-6',
    name: 'Recording Artist Pack',
    slug: 'recording-artist-pack',
    description: 'Essential gear for recording musicians',
    long_description: 'Capture your musical performances with professional quality using our Recording Artist Pack. This bundle includes versatile microphones for vocals and instruments, studio monitors for accurate playback, and a reliable audio interface. Perfect for solo artists and small bands.',
    image_url: 'https://images.unsplash.com/photo-1598653222000-6b7b7a552625?crop=entropy&cs=tinysrgb&fit=max&fm=jpg&q=80&w=1200',
    video_url: 'https://www.youtube.com/embed/dQw4w9WgXcQ',
    gallery_images: [
      'https://images.unsplash.com/photo-1598653222000-6b7b7a552625?crop=entropy&cs=tinysrgb&fit=max&fm=jpg&q=80&w=800',
      'https://images.unsplash.com/photo-1519508234439-4f23643125c1?crop=entropy&cs=tinysrgb&fit=max&fm=jpg&q=80&w=800',
      'https://images.unsplash.com/photo-1598488035139-bdbb2231ce04?crop=entropy&cs=tinysrgb&fit=max&fm=jpg&q=80&w=800',
      'https://images.unsplash.com/photo-1614807536394-cd67bd4a634b?crop=entropy&cs=tinysrgb&fit=max&fm=jpg&q=80&w=800',
    ],
    products: [
      mockProducts[0], // Shure SM7B
      mockProducts[1], // Audio-Technica AT2020
      mockProducts[3], // Yamaha HS5
      mockProducts[4], // Focusrite Scarlett 2i2
      mockProducts[6], // Audio-Technica ATH-M50x
    ],
    original_price: 2199000,
    bundle_price: 1759000,
    discount_percentage: 20,
    category: 'recording',
    in_stock: true,
    is_active: true,
  },
  {
    id: 'bundle-7',
    name: 'Beat Making Station',
    slug: 'beat-making-station',
    description: 'Complete setup for beat makers and producers',
    long_description: 'Create chart-topping beats with our Beat Making Station bundle. Featuring MIDI controllers, studio monitors for accurate sound design, professional headphones, and an audio interface. Everything you need to produce professional beats from your home studio.',
    image_url: 'https://images.unsplash.com/photo-1598488035139-bdbb2231ce04?crop=entropy&cs=tinysrgb&fit=max&fm=jpg&q=80&w=1200',
    video_url: 'https://www.youtube.com/embed/dQw4w9WgXcQ',
    gallery_images: [
      'https://images.unsplash.com/photo-1598488035139-bdbb2231ce04?crop=entropy&cs=tinysrgb&fit=max&fm=jpg&q=80&w=800',
      'https://images.unsplash.com/photo-1487180144351-b8472da7d491?crop=entropy&cs=tinysrgb&fit=max&fm=jpg&q=80&w=800',
      'https://images.unsplash.com/photo-1519508234439-4f23643125c1?crop=entropy&cs=tinysrgb&fit=max&fm=jpg&q=80&w=800',
      'https://images.unsplash.com/photo-1520523839897-bd0b52f945a0?crop=entropy&cs=tinysrgb&fit=max&fm=jpg&q=80&w=800',
    ],
    products: [
      mockProducts[11], // Akai MPK Mini
      mockProducts[2], // KRK Rokit 5 G4
      mockProducts[6], // Audio-Technica ATH-M50x
      mockProducts[4], // Focusrite Scarlett 2i2
    ],
    original_price: 1549000,
    bundle_price: 1239000,
    discount_percentage: 20,
    category: 'production',
    in_stock: true,
    is_active: true,
  },
  {
    id: 'bundle-8',
    name: 'Live Streaming Studio',
    slug: 'live-streaming-studio',
    description: 'Professional setup for live streaming and content creation',
    long_description: 'Take your live streams to the next level with our Live Streaming Studio bundle. Features broadcast-quality microphones, studio monitors, and professional audio interface with low latency. Perfect for Twitch streamers, YouTube live creators, and online performers.',
    image_url: 'https://images.unsplash.com/photo-1614807536394-cd67bd4a634b?crop=entropy&cs=tinysrgb&fit=max&fm=jpg&q=80&w=1200',
    video_url: 'https://www.youtube.com/embed/dQw4w9WgXcQ',
    gallery_images: [
      'https://images.unsplash.com/photo-1614807536394-cd67bd4a634b?crop=entropy&cs=tinysrgb&fit=max&fm=jpg&q=80&w=800',
      'https://images.unsplash.com/photo-1590602847861-f357a9332bbc?crop=entropy&cs=tinysrgb&fit=max&fm=jpg&q=80&w=800',
      'https://images.unsplash.com/photo-1598488035139-bdbb2231ce04?crop=entropy&cs=tinysrgb&fit=max&fm=jpg&q=80&w=800',
      'https://images.unsplash.com/photo-1487180144351-b8472da7d491?crop=entropy&cs=tinysrgb&fit=max&fm=jpg&q=80&w=800',
    ],
    products: [
      mockProducts[0], // Shure SM7B
      mockProducts[3], // Yamaha HS5
      mockProducts[4], // Focusrite Scarlett 2i2
      mockProducts[7], // Sony MDR-7506
    ],
    original_price: 1799000,
    bundle_price: 1439000,
    discount_percentage: 20,
    category: 'podcast',
    in_stock: true,
    is_active: true,
  },
];