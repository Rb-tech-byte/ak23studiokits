import { Product } from './product';

export interface Bundle {
  id: string;
  name: string;
  slug: string;
  description: string;
  long_description: string;
  image_url: string;
  video_url?: string;
  original_price: number;
  bundle_price: number;
  original_price_tzs?: number;
  bundle_price_tzs?: number;
  discount_percentage: number;
  category: string;
  is_active: boolean;
  in_stock: boolean;
  products?: Product[];
  gallery_images?: string[];
  created_at?: string;
  updated_at?: string;
}