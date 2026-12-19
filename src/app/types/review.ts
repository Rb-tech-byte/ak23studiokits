export interface ReviewMedia {
    type: 'image' | 'video' | 'photo';
    url: string;
    thumbnail?: string;
}

export interface ReviewProduct {
    id: string | number;
    name: string;
    slug: string;
    image_url: string | null;
    price_tzs: number;
    price_usd: number;
}

export interface ReviewItem {
    id: number;
    product_id?: string | number | null;
    customer_name: string;
    masked_name: string;
    customer_picture: string | null;
    product_photo?: string | null;
    country_code: string;
    country_name: string;
    country_flag?: string;
    variation: string | null;
    message: string;
    rating: number;
    media: ReviewMedia[];
    tags: string[];
    helpful_count: number;
    supplier_reply: string | null;
    supplier_reply_at: string | null;
    verified_purchase: boolean;
    status?: string;
    token?: string | null;
    created_at: string;
    updated_at?: string | null;
    product: ReviewProduct | null;
}

export interface TagSummary {
    tag: string;
    count: number;
}

export interface ReviewsResponse {
    success: boolean;
    data: ReviewItem[];
    total: number;
    total_overall: number;
    with_media_count: number;
    average_rating: number;
    rating_breakdown: Record<string, number>;
    tags_summary: TagSummary[];
    limit: number;
    offset: number;
}

export interface ReviewSubmitPayload {
    customer_name: string;
    message: string;
    rating: number;
    product_id?: string | number;
    country_code?: string;
    country_name?: string;
    variation?: string;
    tags?: string[];
    token?: string;
    confirmed?: boolean;
    customer_picture?: File | null;
    photos?: File[];
    video?: File | Blob | null;
}
