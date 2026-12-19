import React, { useState, useEffect, useCallback } from 'react';
import { motion, AnimatePresence } from 'motion/react';
import {
  Star, ChevronDown, Plus, X, Upload, CheckCircle2, AlertCircle,
  User, Camera, Video, MessageSquare, Sparkles, ThumbsUp,
  ArrowRight, Globe, Image as ImageIcon, Play,
  Package, Search, ChevronLeft, ChevronRight
} from 'lucide-react';
import { Link, useSearchParams } from 'react-router';
import api from '../services/api';
import { getAbsoluteUrl } from '../utils/url';
import { ReviewItem, TagSummary } from '../types/review';
import { ReviewMediaModal } from '../components/reviews/ReviewMediaModal';
import { VideoRecorder } from '../components/reviews/VideoRecorder';
import { SearchableProductSelect } from '../components/reviews/SearchableProductSelect';
import { useCurrency } from '../context/currency-context';
import { useLanguage } from '../context/language-context';

// Common countries for quick selection
const POPULAR_COUNTRIES = [
  { code: 'TZ', name: 'Tanzania', flag: '🇹🇿' },
  { code: 'KE', name: 'Kenya', flag: '🇰🇪' },
  { code: 'UG', name: 'Uganda', flag: '🇺🇬' },
  { code: 'NG', name: 'Nigeria', flag: '🇳🇬' },
  { code: 'ZA', name: 'South Africa', flag: '🇿🇦' },
  { code: 'US', name: 'United States', flag: '🇺🇸' },
  { code: 'GB', name: 'United Kingdom', flag: '🇬🇧' },
  { code: 'IT', name: 'Italy', flag: '🇮🇹' },
  { code: 'IN', name: 'India', flag: '🇮🇳' },
  { code: 'ML', name: 'Mali', flag: '🇲🇱' },
  { code: 'DE', name: 'Germany', flag: '🇩🇪' },
  { code: 'FR', name: 'France', flag: '🇫🇷' },
  { code: 'CA', name: 'Canada', flag: '🇨🇦' },
];

const POPULAR_TAGS = [
  'Excellent service',
  'Great supplier',
  'Beautiful packaging',
  'Fast shipping',
  'Good order',
  'Crystal clear sound',
  'High quality',
  'Easy to set up',
  'Super responsive',
  'Accurate description'
];

/* ─── Star Rating Component ─── */
function StarRating({ value, onChange, size = 'md' }: { value: number; onChange?: (v: number) => void; size?: 'sm' | 'md' | 'lg' }) {
  const [hovered, setHovered] = useState(0);
  const sz = size === 'sm' ? 'h-3.5 w-3.5' : size === 'lg' ? 'h-7 w-7' : 'h-5 w-5';
  return (
    <div className="flex items-center gap-1">
      {[1, 2, 3, 4, 5].map((star) => (
        <button
          key={star}
          type="button"
          onClick={() => onChange?.(star)}
          onMouseEnter={() => onChange && setHovered(star)}
          onMouseLeave={() => onChange && setHovered(0)}
          className={onChange ? 'cursor-pointer p-0.5 hover:scale-110 transition-transform' : 'cursor-default'}
        >
          <Star
            className={`${sz} transition-colors ${
              (hovered || value) >= star ? 'fill-[#FBB034] text-[#FBB034]' : 'text-muted-foreground/30'
            }`}
          />
        </button>
      ))}
    </div>
  );
}

/* ─── Alibaba-Style Review Card ─── */
function AlibabaReviewCard({
  review,
  onOpenMedia,
  onVote,
  isVoted,
  formatPrice,
  t,
}: {
  review: ReviewItem;
  onOpenMedia: (reviewId: number, mediaIndex: number) => void;
  onVote: (reviewId: number) => void;
  isVoted: boolean;
  formatPrice: (usd: any, tzs?: any) => string;
  t: (key: string) => string;
}) {
  const getCountryFlag = (code: string) => {
    if (!code || code.length !== 2) return '🇹🇿';
    const codePoints = code
      .toUpperCase()
      .split('')
      .map((char) => 127397 + char.charCodeAt(0));
    return String.fromCodePoint(...codePoints);
  };

  return (
    <motion.div
      initial={{ opacity: 0, y: 15 }}
      animate={{ opacity: 1, y: 0 }}
      className="border-b border-border pb-8 pt-6 space-y-4 text-foreground"
    >
      {/* ── Reviewer Header & Date ── */}
      <div className="flex items-start justify-between gap-4">
        <div className="flex items-center gap-3">
          {/* Avatar Circle */}
          <div className="w-10 h-10 rounded-full bg-gradient-to-br from-[#e056fd] to-[#686de0] text-white flex items-center justify-center font-bold text-base shadow-sm flex-shrink-0 overflow-hidden">
            {review.customer_picture ? (
              <img
                src={getAbsoluteUrl(review.customer_picture)}
                alt={review.customer_name}
                className="w-full h-full rounded-full object-cover"
                onError={(e) => {
                  (e.currentTarget as HTMLElement).style.display = 'none';
                }}
              />
            ) : (
              review.customer_name.charAt(0).toUpperCase()
            )}
          </div>
          <div>
            <div className="flex items-center gap-2">
              <span className="font-bold text-sm text-foreground">
                {review.masked_name || review.customer_name}
              </span>
              <span className="text-base" title={review.country_name}>
                {getCountryFlag(review.country_code)}
              </span>
              <span className="text-xs text-muted-foreground">{review.country_name}</span>
            </div>
          </div>
        </div>

        {/* Date */}
        <span className="text-xs text-muted-foreground font-medium">
          {new Date(review.created_at).toLocaleDateString('en-US', {
            month: 'short',
            day: 'numeric',
            year: 'numeric',
          })}
        </span>
      </div>

      {/* ── Stars & Variation ── */}
      <div className="space-y-1">
        <StarRating value={review.rating} size="sm" />
        {review.variation && (
          <p className="text-xs text-muted-foreground font-medium pt-0.5">
            {review.variation.startsWith('Color') || review.variation.startsWith('Edition') || review.variation.startsWith('Format')
              ? review.variation
              : `${t('reviews.option')}: ${review.variation}`}
          </p>
        )}
      </div>

      {/* ── Review Message ── */}
      <p className="text-sm text-foreground/90 leading-relaxed font-normal whitespace-pre-line">
        {review.message}
      </p>

      {/* ── Photos & Videos Grid ── */}
      {(() => {
        const mediaItems = (review.media && review.media.length > 0)
          ? review.media
          : (review.product_photo ? [{ type: 'photo' as const, url: review.product_photo, thumbnail: review.product_photo }] : []);
        if (mediaItems.length === 0) return null;
        return (
          <div className="flex flex-wrap gap-3 pt-1">
            {mediaItems.map((item, idx) => (
              <button
                key={idx}
                type="button"
                onClick={() => onOpenMedia(review.id, idx)}
                className="relative w-20 h-20 sm:w-24 sm:h-24 rounded-2xl overflow-hidden border border-border bg-secondary/30 dark:bg-card group hover:border-[#FBB034] hover:shadow-[0_0_15px_rgba(251,176,52,0.3)] transition-all cursor-pointer"
              >
                {item.type === 'video' ? (
                  <div className="w-full h-full bg-slate-800 flex items-center justify-center">
                    <Play className="w-7 h-7 text-[#FBB034] fill-[#FBB034] group-hover:scale-110 transition-transform" />
                    <span className="absolute bottom-1 right-1 px-1.5 py-0.5 rounded bg-black/80 text-[10px] font-bold text-[#FBB034]">
                      VIDEO
                    </span>
                  </div>
                ) : (
                  <img
                    src={getAbsoluteUrl(item.thumbnail || item.url)}
                    alt="Review photo"
                    className="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300"
                    onError={(e) => {
                      (e.currentTarget as HTMLElement).style.display = 'none';
                    }}
                  />
                )}
              </button>
            ))}
          </div>
        );
      })()}

      {/* ── Tags List ── */}
      {review.tags && review.tags.length > 0 && (
        <div className="flex flex-wrap gap-2 pt-1">
          {review.tags.map((tagItem, i) => (
            <span
              key={i}
              className="text-xs px-2.5 py-1 rounded-full bg-secondary border border-border text-muted-foreground"
            >
              ✓ {tagItem}
            </span>
          ))}
        </div>
      )}

      {/* ── Supplier's Reply ── */}
      {review.supplier_reply && (
        <div className="rounded-2xl bg-secondary/40 border border-border p-4 space-y-1.5 my-2">
          <p className="text-xs font-bold text-[#FBB034] uppercase tracking-wider">
            Supplier's reply:
          </p>
          <p className="text-xs text-foreground/80 leading-relaxed italic">
            "{review.supplier_reply}"
          </p>
        </div>
      )}

      {/* ── Purchased Item Snippet ── */}
      {review.product && (
        <div className="pt-2">
          <Link
            to={`/products/${review.product.slug || review.product.id}`}
            className="group flex items-center justify-between p-3.5 rounded-2xl bg-secondary/30 border border-border hover:border-[#FBB034]/40 hover:bg-secondary/60 transition-all shadow-xs"
          >
            <div className="flex items-center gap-3 min-w-0">
              <div className="w-10 h-10 rounded-xl bg-secondary flex-shrink-0 border border-border flex items-center justify-center overflow-hidden p-1">
                {review.product.image_url ? (
                  <img
                    src={getAbsoluteUrl(review.product.image_url)}
                    alt={review.product.name}
                    className="w-full h-full object-contain group-hover:scale-105 transition-transform"
                  />
                ) : (
                  <Package className="w-5 h-5 text-muted-foreground" />
                )}
              </div>
              <div className="min-w-0">
                <p className="text-xs font-bold text-foreground truncate group-hover:text-[#FBB034] transition-colors">
                  {review.product.name}
                </p>
                <p className="text-xs font-bold text-[#FBB034]">
                  {formatPrice(review.product.price_usd, review.product.price_tzs)}
                </p>
              </div>
            </div>
            <span className="text-xs font-semibold text-muted-foreground group-hover:text-[#FBB034] flex items-center gap-1 group-hover:translate-x-1 transition-all flex-shrink-0">
              {t('common.viewDetails')} <ArrowRight className="w-3.5 h-3.5" />
            </span>
          </Link>
        </div>
      )}

      {/* ── Action: Helpful Button ── */}
      <div className="pt-1 flex items-center gap-4">
        <button
          type="button"
          onClick={() => onVote(review.id)}
          className={`inline-flex items-center gap-1.5 px-3.5 py-1.5 rounded-xl text-xs font-medium border transition-all ${
            isVoted
              ? 'bg-[#FBB034]/20 border-[#FBB034] text-[#FBB034]'
              : 'bg-secondary border-border text-muted-foreground hover:text-foreground hover:border-[#FBB034]/40'
          }`}
        >
          <ThumbsUp className={`w-3.5 h-3.5 ${isVoted ? 'fill-[#FBB034]' : ''}`} />
          <span>{t('reviews.helpful')} ({review.helpful_count})</span>
        </button>
      </div>
    </motion.div>
  );
}

/* ─── Submit Review Modal (Multi-Photo + Video Recording) ─── */
function SubmitReviewModal({
  token,
  onClose,
  onSuccess,
}: {
  token?: string;
  onClose: () => void;
  onSuccess: () => void;
}) {
  const { t } = useLanguage();
  const [step, setStep] = useState<'form' | 'success'>('form');
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState('');

  // Form Fields
  const [productId, setProductId] = useState('');
  const [rating, setRating] = useState(5);
  const [variation, setVariation] = useState('');
  const [customerName, setCustomerName] = useState('');
  const [countryCode, setCountryCode] = useState('TZ');
  const [countryName, setCountryName] = useState('Tanzania');
  const [selectedTags, setSelectedTags] = useState<string[]>([]);
  const [message, setMessage] = useState('');
  const [confirmed, setConfirmed] = useState(true);

  // Photos (Multi-file upload, up to 6)
  const [photoFiles, setPhotoFiles] = useState<File[]>([]);
  const [photoPreviews, setPhotoPreviews] = useState<string[]>([]);

  // Video (Single video file or live recording)
  const [videoFile, setVideoFile] = useState<File | null>(null);
  const [videoPreview, setVideoPreview] = useState<string | null>(null);
  const [showRecorder, setShowRecorder] = useState(false);

  const handleCountryChange = (e: React.ChangeEvent<HTMLSelectElement>) => {
    const code = e.target.value;
    setCountryCode(code);
    const found = POPULAR_COUNTRIES.find((c) => c.code === code);
    if (found) setCountryName(found.name);
  };

  const toggleTag = (tag: string) => {
    setSelectedTags((prev) =>
      prev.includes(tag) ? prev.filter((t) => t !== tag) : [...prev, tag]
    );
  };

  const handlePhotoUpload = (e: React.ChangeEvent<HTMLInputElement>) => {
    const files = Array.from(e.target.files || []);
    if (!files.length) return;

    // Filter valid images under 5MB
    const valid = files.filter((f) => {
      if (!f.type.startsWith('image/')) return false;
      if (f.size > 5 * 1024 * 1024) return false;
      return true;
    });

    const combined = [...photoFiles, ...valid].slice(0, 6);
    setPhotoFiles(combined);

    // Create object URLs for previews
    const previews = combined.map((f) => URL.createObjectURL(f));
    setPhotoPreviews(previews);
  };

  const removePhoto = (index: number) => {
    const nextFiles = photoFiles.filter((_, i) => i !== index);
    setPhotoFiles(nextFiles);
    const nextPreviews = photoPreviews.filter((_, i) => i !== index);
    setPhotoPreviews(nextPreviews);
  };

  const handleVideoUpload = (e: React.ChangeEvent<HTMLInputElement>) => {
    const file = e.target.files?.[0];
    if (!file) return;

    if (file.size > 5 * 1024 * 1024) {
      setError('Video file exceeds the 5MB size limit. Please upload a smaller video clip.');
      return;
    }

    setVideoFile(file);
    setVideoPreview(URL.createObjectURL(file));
    setError('');
  };

  const handleRecordedVideo = (file: File) => {
    setShowRecorder(false);
    setVideoFile(file);
    setVideoPreview(URL.createObjectURL(file));
    setError('');
  };

  const removeVideo = () => {
    setVideoFile(null);
    setVideoPreview(null);
  };

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!productId) {
      setError('Please select the purchased product.');
      return;
    }
    if (!customerName.trim()) {
      setError('Please enter your name.');
      return;
    }
    if (!message.trim()) {
      setError('Please write a short review description.');
      return;
    }
    if (!confirmed) {
      setError('Please confirm that this review represents your honest experience.');
      return;
    }

    setLoading(true);
    setError('');

    try {
      const formData = new FormData();
      formData.append('product_id', productId);
      formData.append('rating', String(rating));
      formData.append('variation', variation);
      formData.append('customer_name', customerName);
      formData.append('country_code', countryCode);
      formData.append('country_name', countryName);
      formData.append('message', message);
      formData.append('tags', JSON.stringify(selectedTags));

      // Append photos
      photoFiles.forEach((file) => {
        formData.append('photos[]', file);
      });

      // Append video
      if (videoFile) {
        formData.append('video', videoFile);
      }

      const res = await api.reviews.submit(formData);
      if (res.success) {
        setStep('success');
        onSuccess();
      } else {
        setError(res.message || res.error || 'Failed to submit review. Please try again.');
      }
    } catch (err: any) {
      setError(err.message || 'Network error while submitting review.');
    } finally {
      setLoading(false);
    }
  };

  return (
    <motion.div
      initial={{ opacity: 0 }}
      animate={{ opacity: 1 }}
      exit={{ opacity: 0 }}
      className="fixed inset-0 z-[160] flex items-center justify-center p-3 sm:p-6 bg-black/85 backdrop-blur-md overflow-y-auto"
      onClick={(e) => e.target === e.currentTarget && onClose()}
    >
      <motion.div
        initial={{ scale: 0.95, y: 20 }}
        animate={{ scale: 1, y: 0 }}
        exit={{ scale: 0.95, y: 20 }}
        className="relative w-full max-w-2xl bg-card border border-border rounded-3xl p-6 sm:p-8 max-h-[90vh] overflow-y-auto shadow-2xl text-foreground"
      >
        <button
          onClick={onClose}
          className="absolute top-5 right-5 p-2 rounded-xl text-muted-foreground hover:text-foreground hover:bg-secondary transition-all"
        >
          <X className="w-5 h-5" />
        </button>

        <AnimatePresence mode="wait">
          {step === 'form' ? (
            <motion.div key="form" initial={{ opacity: 0 }} animate={{ opacity: 1 }}>
              <div className="mb-6">
                <span className="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-[#FBB034]/10 text-[#FBB034] text-xs font-bold mb-2">
                  <Sparkles className="w-3.5 h-3.5" /> {t('reviews.verifiedFeedback')}
                </span>
                <h2 className="text-2xl font-black text-foreground">{t('reviews.submitModalTitle')}</h2>
                <p className="text-muted-foreground text-xs sm:text-sm mt-1">
                  {t('reviews.submitModalSubtitle')}
                </p>
              </div>

              {error && (
                <div className="p-3.5 mb-5 rounded-2xl bg-red-500/10 border border-red-500/20 flex items-center gap-2.5 text-xs sm:text-sm text-red-500">
                  <AlertCircle className="w-4 h-4 flex-shrink-0 text-red-500" />
                  {error}
                </div>
              )}

              <form onSubmit={handleSubmit} className="space-y-5">
                {/* 1. Real-time Searchable Product Selector */}
                <SearchableProductSelect
                  selectedProductId={productId}
                  onSelectProduct={(p) => setProductId(p ? String(p.id) : '')}
                />

                {/* 2. Rating & Variation */}
                <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                  <div>
                    <label className="text-xs font-bold text-muted-foreground uppercase tracking-wider block mb-2">
                      {t('reviews.overallRating')} *
                    </label>
                    <div className="pt-1">
                      <StarRating value={rating} onChange={setRating} size="lg" />
                    </div>
                  </div>

                  <div>
                    <label className="text-xs font-bold text-muted-foreground uppercase tracking-wider block mb-2">
                      {t('reviews.productVariation')}
                    </label>
                    <input
                      type="text"
                      value={variation}
                      onChange={(e) => setVariation(e.target.value)}
                      placeholder={t('reviews.variationPlaceholder')}
                      className="w-full px-4 py-3 rounded-2xl bg-secondary/40 border border-border text-foreground placeholder:text-muted-foreground text-xs sm:text-sm focus:outline-none focus:border-[#FBB034] transition-all"
                    />
                  </div>
                </div>

                {/* 3. Name & Country */}
                <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                  <div>
                    <label className="text-xs font-bold text-muted-foreground uppercase tracking-wider block mb-2">
                      {t('reviews.yourName')} *
                    </label>
                    <div className="relative">
                      <User className="absolute left-3.5 top-1/2 -translate-y-1/2 w-4 h-4 text-muted-foreground" />
                      <input
                        type="text"
                        value={customerName}
                        onChange={(e) => setCustomerName(e.target.value)}
                        placeholder={t('reviews.namePlaceholder')}
                        className="w-full pl-10 pr-4 py-3 rounded-2xl bg-secondary/40 border border-border text-foreground placeholder:text-muted-foreground text-xs sm:text-sm focus:outline-none focus:border-[#FBB034] transition-all"
                      />
                    </div>
                  </div>

                  <div>
                    <label className="text-xs font-bold text-muted-foreground uppercase tracking-wider block mb-2">
                      {t('reviews.country')} *
                    </label>
                    <select
                      value={countryCode}
                      onChange={handleCountryChange}
                      className="w-full px-4 py-3 rounded-2xl bg-secondary/40 border border-border text-foreground text-xs sm:text-sm focus:outline-none focus:border-[#FBB034] transition-all"
                    >
                      {POPULAR_COUNTRIES.map((c) => (
                        <option key={c.code} value={c.code} className="bg-card text-foreground">
                          {c.flag} {c.name}
                        </option>
                      ))}
                    </select>
                  </div>
                </div>

                {/* 4. Highlight Tags */}
                <div>
                  <label className="text-xs font-bold text-muted-foreground uppercase tracking-wider block mb-2">
                    {t('reviews.reviewHighlights')}
                  </label>
                  <div className="flex flex-wrap gap-2">
                    {POPULAR_TAGS.map((tag) => {
                      const active = selectedTags.includes(tag);
                      return (
                        <button
                          key={tag}
                          type="button"
                          onClick={() => toggleTag(tag)}
                          className={`text-xs px-3 py-1.5 rounded-full border transition-all ${
                            active
                              ? 'bg-[#FBB034] text-black border-[#FBB034] font-bold shadow-md'
                              : 'bg-secondary border-border text-muted-foreground hover:border-[#FBB034]/40 hover:text-foreground'
                          }`}
                        >
                          {active ? '✓ ' : '+ '}
                          {tag}
                        </button>
                      );
                    })}
                  </div>
                </div>

                {/* 5. Review Text */}
                <div>
                  <label className="text-xs font-bold text-muted-foreground uppercase tracking-wider block mb-2">
                    {t('reviews.detailedReview')} *
                  </label>
                  <textarea
                    value={message}
                    onChange={(e) => setMessage(e.target.value)}
                    rows={4}
                    placeholder={t('reviews.detailedReviewPlaceholder')}
                    className="w-full px-4 py-3 rounded-2xl bg-secondary/40 border border-border text-foreground placeholder:text-muted-foreground text-xs sm:text-sm focus:outline-none focus:border-[#FBB034] transition-all resize-none"
                  />
                  <div className="flex justify-between text-[11px] text-muted-foreground mt-1">
                    <span>{t('reviews.reviewTip')}</span>
                    <span>{message.length} {t('reviews.characters')}</span>
                  </div>
                </div>

                {/* 6. Multi-Photo Upload */}
                <div>
                  <label className="text-xs font-bold text-muted-foreground uppercase tracking-wider block mb-2">
                    {t('reviews.uploadPhotos')}
                  </label>
                  <div className="grid grid-cols-3 sm:grid-cols-6 gap-3">
                    {photoPreviews.map((src, i) => (
                      <div key={i} className="relative w-full aspect-square rounded-2xl overflow-hidden border border-border group bg-secondary">
                        <img src={src} alt="Preview" className="w-full h-full object-cover" />
                        <button
                          type="button"
                          onClick={() => removePhoto(i)}
                          className="absolute top-1 right-1 p-1 rounded-full bg-black/80 text-white hover:bg-red-500 transition-colors"
                        >
                          <X className="w-3 h-3" />
                        </button>
                      </div>
                    ))}

                    {photoPreviews.length < 6 && (
                      <label className="w-full aspect-square rounded-2xl border-2 border-dashed border-border hover:border-[#FBB034]/50 flex flex-col items-center justify-center text-muted-foreground hover:text-foreground cursor-pointer transition-all bg-secondary/30">
                        <input
                          type="file"
                          multiple
                          accept="image/jpeg,image/png,image/webp"
                          onChange={handlePhotoUpload}
                          className="hidden"
                        />
                        <ImageIcon className="w-6 h-6 mb-1 text-[#FBB034]" />
                        <span className="text-[10px] font-bold">{t('reviews.uploadButton')}</span>
                      </label>
                    )}
                  </div>
                </div>

                {/* 7. Video Upload & Live Video Recording */}
                <div>
                  <label className="text-xs font-bold text-muted-foreground uppercase tracking-wider block mb-2">
                    {t('reviews.videoReview')}
                  </label>

                  {showRecorder ? (
                    <VideoRecorder
                      onVideoRecorded={handleRecordedVideo}
                      onCancel={() => setShowRecorder(false)}
                    />
                  ) : videoPreview ? (
                    <div className="relative w-full max-w-sm aspect-video rounded-2xl overflow-hidden border border-[#FBB034]/40 bg-black">
                      <video src={videoPreview} controls className="w-full h-full object-contain" />
                      <button
                        type="button"
                        onClick={removeVideo}
                        className="absolute top-2 right-2 p-1.5 rounded-full bg-black/80 text-white hover:bg-red-500 transition-colors"
                      >
                        <X className="w-4 h-4" />
                      </button>
                    </div>
                  ) : (
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                      {/* Option A: File Upload */}
                      <label className="p-4 rounded-2xl border border-dashed border-border hover:border-[#FBB034]/40 flex items-center gap-3 cursor-pointer bg-secondary/30 hover:bg-secondary/60 transition-all">
                        <input
                          type="file"
                          accept="video/mp4,video/webm,video/quicktime,video/ogg"
                          onChange={handleVideoUpload}
                          className="hidden"
                        />
                        <div className="w-10 h-10 rounded-xl bg-secondary flex items-center justify-center text-[#FBB034] border border-border">
                          <Upload className="w-5 h-5" />
                        </div>
                        <div>
                          <p className="text-xs font-bold text-foreground">{t('reviews.uploadVideoFile')}</p>
                          <p className="text-[10px] text-muted-foreground">MP4, WEBM, MOV (Max 5MB)</p>
                        </div>
                      </label>

                      {/* Option B: Record Live */}
                      <button
                        type="button"
                        onClick={() => setShowRecorder(true)}
                        className="p-4 rounded-2xl border border-dashed border-border hover:border-red-500/50 flex items-center gap-3 cursor-pointer bg-secondary/30 hover:bg-secondary/60 text-left transition-all group"
                      >
                        <div className="w-10 h-10 rounded-xl bg-red-500/10 group-hover:bg-red-500 flex items-center justify-center text-red-500 group-hover:text-white transition-all border border-red-500/20">
                          <Video className="w-5 h-5" />
                        </div>
                        <div>
                          <p className="text-xs font-bold text-foreground">{t('reviews.recordOrUpload')}</p>
                          <p className="text-[10px] text-muted-foreground">Use camera or webcam</p>
                        </div>
                      </button>
                    </div>
                  )}
                </div>

                {/* 8. Confirmation Checkbox */}
                <label className="flex items-center gap-3 cursor-pointer pt-2">
                  <input
                    type="checkbox"
                    checked={confirmed}
                    onChange={(e) => setConfirmed(e.target.checked)}
                    className="w-4 h-4 rounded text-[#FBB034] focus:ring-[#FBB034]"
                  />
                  <span className="text-xs text-muted-foreground">
                    I confirm that I received and tested this item and this review represents my honest experience.
                  </span>
                </label>

                {/* Submit Button */}
                <button
                  type="submit"
                  disabled={loading}
                  className="w-full py-4 rounded-2xl bg-[#FBB034] text-black font-black text-sm hover:bg-[#FBB034]/90 active:scale-[0.99] transition-all disabled:opacity-50 shadow-lg shadow-[#FBB034]/20 mt-4"
                >
                  {loading ? (
                    <span className="flex items-center justify-center gap-2">
                      <div className="w-4 h-4 border-2 border-black/30 border-t-black rounded-full animate-spin" />
                      {t('reviews.submitting')}
                    </span>
                  ) : (
                    `${t('reviews.submitButton')} ✦`
                  )}
                </button>
              </form>
            </motion.div>
          ) : (
            <motion.div
              key="success"
              initial={{ opacity: 0, scale: 0.9 }}
              animate={{ opacity: 1, scale: 1 }}
              className="text-center py-12"
            >
              <div className="w-20 h-20 mx-auto mb-6 rounded-full bg-emerald-500/20 flex items-center justify-center border border-emerald-500/30">
                <CheckCircle2 className="w-10 h-10 text-emerald-500" />
              </div>
              <h2 className="text-3xl font-black text-foreground mb-2">{t('reviews.submitSuccessTitle')} 🎉</h2>
              <p className="text-muted-foreground text-sm max-w-sm mx-auto mb-8">
                {t('reviews.submitSuccessSubtitle')}
              </p>
              <button
                onClick={onClose}
                className="px-8 py-3.5 rounded-2xl bg-[#FBB034] text-black font-black text-sm hover:bg-[#FBB034]/90 transition-all shadow-lg"
              >
                OK
              </button>
            </motion.div>
          )}
        </AnimatePresence>
      </motion.div>
    </motion.div>
  );
}

/* ─── Main Reviews Page Component ─── */
export function Review() {
  const [searchParams] = useSearchParams();
  const token = searchParams.get('token') || undefined;
  const initialProductId = searchParams.get('product_id') || undefined;

  const { t, language } = useLanguage();
  const { formatPrice, currency, exchangeRate } = useCurrency();

  const [reviews, setReviews] = useState<ReviewItem[]>([]);
  const [total, setTotal] = useState(0);
  const [totalOverall, setTotalOverall] = useState(0);
  const [withMediaCount, setWithMediaCount] = useState(0);
  const [averageRating, setAverageRating] = useState(5.0);
  const [ratingBreakdown, setRatingBreakdown] = useState<Record<string, number>>({ '5': 0, '4': 0, '3': 0, '2': 0, '1': 0 });
  const [tagsSummary, setTagsSummary] = useState<TagSummary[]>([]);
  const [loading, setLoading] = useState(true);

  // Filters
  const [activeFilter, setActiveFilter] = useState<'all' | 'media' | '5' | '4' | '3' | '2' | '1'>('all');
  const [selectedTag, setSelectedTag] = useState<string>('');
  const [searchQuery, setSearchQuery] = useState<string>('');
  const [sortBy, setSortBy] = useState<'relevant' | 'newest' | 'rating_high' | 'rating_low' | 'media_first'>('relevant');
  const [showOriginal, setShowOriginal] = useState<boolean>(false);
  const [page, setPage] = useState(0);
  const PER_PAGE = 5;

  // Modals
  const [submitModalOpen, setSubmitModalOpen] = useState(false);
  const [mediaModalOpen, setMediaModalOpen] = useState(false);
  const [modalInitialReviewId, setModalInitialReviewId] = useState<number>(0);
  const [modalInitialMediaIndex, setModalInitialMediaIndex] = useState<number>(0);

  // Upvoted reviews tracking
  const [votedReviewIds, setVotedReviewIds] = useState<Set<number>>(new Set());

  // Auto-open submit modal if review link token is present
  useEffect(() => {
    if (token) setSubmitModalOpen(true);
  }, [token]);

  const loadReviews = useCallback(
    async (pageToLoad: number, isReset = false) => {
      setLoading(true);
      const offset = pageToLoad * PER_PAGE;
      try {
        const res = await api.reviews.getApproved({
          limit: PER_PAGE,
          offset,
          filter: activeFilter,
          tag: selectedTag || undefined,
          search: searchQuery.trim() || undefined,
          product_id: initialProductId,
          sort: sortBy,
        });

        if (res.success) {
          // PHP returns { data: { reviews: [...], summary: {...}, pagination: {...} } }
          const payload: any = res.data;
          const incoming: any[] = Array.isArray(payload)
            ? payload
            : Array.isArray(payload?.reviews)
            ? payload.reviews
            : [];
          const summary = payload?.summary ?? {};
          const pagination = payload?.pagination ?? {};

          setReviews((prev) => {
            if (isReset || pageToLoad === 0) return incoming;
            const existingIds = new Set(prev.map((r) => r.id));
            return [...prev, ...incoming.filter((r) => !existingIds.has(r.id))];
          });

          setTotal(Number(summary.total_reviews ?? res.total ?? pagination.count ?? 0));
          setTotalOverall(Number(summary.total_reviews ?? res.total_overall ?? 0));
          setWithMediaCount(Number(res.with_media_count ?? 0));
          setAverageRating(Number(summary.average_rating ?? res.average_rating ?? 0));
          setRatingBreakdown(
            summary.rating_breakdown && typeof summary.rating_breakdown === 'object'
              ? summary.rating_breakdown
              : { '5': 0, '4': 0, '3': 0, '2': 0, '1': 0 }
          );
          setTagsSummary(Array.isArray(res.tags_summary) ? res.tags_summary : []);
        }
      } catch (err) {
      } finally {
        setLoading(false);
      }
    },
    [activeFilter, selectedTag, searchQuery, sortBy, initialProductId]
  );

  // Debounced fetch on search or instant on filter changes
  useEffect(() => {
    setPage(0);
    const delay = searchQuery ? 200 : 0;
    const timer = setTimeout(() => {
      loadReviews(0, true);
    }, delay);
    return () => clearTimeout(timer);
  }, [loadReviews, searchQuery, activeFilter, selectedTag, sortBy]);

  const handleOpenMediaModal = (reviewId: number, mediaIndex = 0) => {
    setModalInitialReviewId(reviewId);
    setModalInitialMediaIndex(mediaIndex);
    setMediaModalOpen(true);
  };

  const handleVoteHelpful = async (reviewId: number) => {
    try {
      const res = await api.reviews.vote(reviewId);
      if (res.success) {
        setReviews((prev) =>
          prev.map((r) =>
            r.id === reviewId ? { ...r, helpful_count: res.helpful_count } : r
          )
        );
        setVotedReviewIds((prev) => {
          const next = new Set(prev);
          if (res.voted) next.add(reviewId);
          else next.delete(reviewId);
          return next;
        });
      }
    } catch (e) {}
  };

  return (
    <div className="min-h-screen pt-24 pb-20 bg-background text-foreground transition-colors duration-300">
      <div className="container mx-auto px-4 max-w-5xl">
        {/* ── Top Header & Rating Overview ── */}
        <div className="bg-card border border-border rounded-3xl p-6 sm:p-8 mb-8 shadow-md">
          <div className="flex flex-col md:flex-row items-start md:items-center justify-between gap-6">
            <div>
              <div className="flex items-center gap-2 mb-1">
                <span className="w-2 h-2 rounded-full bg-[#FBB034] animate-ping" />
                <span className="text-xs uppercase tracking-widest font-bold text-[#FBB034]">
                  {t('reviews.verifiedBadge')}
                </span>
              </div>
              <h1 className="text-3xl sm:text-4xl font-black text-foreground">{t('reviews.title')}</h1>
              <p className="text-muted-foreground text-xs sm:text-sm mt-1">
                {t('reviews.subtitle')}
              </p>
            </div>

            <button
              onClick={() => setSubmitModalOpen(true)}
              className="inline-flex items-center gap-2 px-6 py-3.5 rounded-2xl bg-[#FBB034] text-black font-black text-sm hover:bg-[#FBB034]/90 active:scale-95 transition-all shadow-lg shadow-[#FBB034]/20 flex-shrink-0"
            >
              <Plus className="w-4 h-4" />
              {t('reviews.writeReview')}
            </button>
          </div>

          {/* Rating Stats Bar */}
          <div className="grid grid-cols-1 md:grid-cols-12 gap-6 mt-8 pt-6 border-t border-border">
            {/* Score & Stars */}
            <div className="md:col-span-4 flex flex-col justify-center">
              <div className="flex items-baseline gap-3">
                <span className="text-5xl font-black text-foreground">{(Number(averageRating) || 0).toFixed(1)}</span>
                <span className="text-muted-foreground text-sm font-semibold">/ 5.0</span>
              </div>
              <div className="flex items-center gap-2 mt-2">
                <StarRating value={Math.round(Number(averageRating) || 0)} size="md" />
                <span className="text-xs text-muted-foreground font-medium">({totalOverall} {t('reviews.reviewsCount')})</span>
              </div>
            </div>

            {/* Breakdown Bars */}
            <div className="md:col-span-8 space-y-1.5">
              {[5, 4, 3, 2, 1].map((star) => {
                const count = ratingBreakdown[String(star)] || 0;
                const pct = totalOverall > 0 ? (count / totalOverall) * 100 : 0;
                return (
                  <div key={star} className="flex items-center gap-3 text-xs text-muted-foreground">
                    <span className="w-12 flex items-center gap-1">
                      {star} <Star className="w-3 h-3 fill-[#FBB034] text-[#FBB034]" />
                    </span>
                    <div className="flex-1 h-2 rounded-full bg-secondary overflow-hidden">
                      <div
                        className="h-full bg-[#FBB034] rounded-full transition-all duration-500"
                        style={{ width: `${pct}%` }}
                      />
                    </div>
                    <span className="w-10 text-right text-muted-foreground text-[11px] font-mono">
                      {count}
                    </span>
                  </div>
                );
              })}
            </div>
          </div>
        </div>

        {/* ── Alibaba Filter Pills & Bar ── */}
        <div className="space-y-4 mb-6">
          {/* Top Row: Real-time Search Input & Sort By */}
          <div className="flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-3">
            <div className="relative flex-1 max-w-md">
              <Search className="w-4 h-4 text-muted-foreground absolute left-3.5 top-1/2 -translate-y-1/2" />
              <input
                type="text"
                value={searchQuery}
                onChange={(e) => setSearchQuery(e.target.value)}
                placeholder={t('reviews.searchPlaceholder')}
                className="w-full pl-10 pr-8 py-2.5 rounded-full bg-secondary/40 border border-border text-foreground placeholder:text-muted-foreground text-xs focus:outline-none focus:border-[#FBB034] transition-all"
              />
              {searchQuery && (
                <button
                  type="button"
                  onClick={() => setSearchQuery('')}
                  className="absolute right-3 top-1/2 -translate-y-1/2 text-muted-foreground hover:text-foreground p-1"
                >
                  <X className="w-3.5 h-3.5" />
                </button>
              )}
            </div>

            {/* Right: Sort By Dropdown */}
            <div className="flex items-center gap-2 self-end sm:self-auto">
              <span className="text-xs text-muted-foreground font-medium">{t('reviews.sortBy')}</span>
              <div className="relative">
                <select
                  value={sortBy}
                  onChange={(e) => setSortBy(e.target.value as any)}
                  className="appearance-none pl-3 pr-7 py-2 rounded-xl bg-secondary/40 border border-border text-xs font-bold text-foreground hover:border-[#FBB034]/40 focus:outline-none focus:border-[#FBB034] transition-all cursor-pointer"
                >
                  <option value="relevant" className="bg-card text-foreground">{t('reviews.sortRelevant')}</option>
                  <option value="newest" className="bg-card text-foreground">{t('reviews.sortNewest')}</option>
                  <option value="rating_high" className="bg-card text-foreground">{t('reviews.sortRatingHigh')}</option>
                  <option value="rating_low" className="bg-card text-foreground">{t('reviews.sortRatingLow')}</option>
                  <option value="media_first" className="bg-card text-foreground">{t('reviews.sortMediaFirst')}</option>
                </select>
                <ChevronDown className="w-3.5 h-3.5 text-muted-foreground absolute right-2.5 top-1/2 -translate-y-1/2 pointer-events-none" />
              </div>
            </div>
          </div>

          {/* Main Filter Tabs */}
          <div className="flex flex-wrap items-center gap-2.5 pt-1">
            {/* All */}
            <button
              onClick={() => {
                setActiveFilter('all');
                setSelectedTag('');
              }}
              className={`px-5 py-2.5 rounded-full text-xs font-bold transition-all ${
                activeFilter === 'all' && !selectedTag
                  ? 'bg-[#FBB034] text-black shadow-md font-black'
                  : 'bg-secondary border border-border text-muted-foreground hover:text-foreground hover:border-[#FBB034]/30'
              }`}
            >
              {t('reviews.filterAll')}
            </button>

            {/* With photos/videos (count) */}
            <button
              onClick={() => {
                setActiveFilter('media');
                setSelectedTag('');
              }}
              className={`px-5 py-2.5 rounded-full text-xs font-bold transition-all flex items-center gap-1.5 ${
                activeFilter === 'media'
                  ? 'bg-[#FBB034] text-black shadow-lg shadow-[#FBB034]/20 font-black'
                  : 'bg-secondary border border-border text-muted-foreground hover:text-foreground hover:border-[#FBB034]/30'
              }`}
            >
              <Camera className="w-3.5 h-3.5" />
              {t('reviews.filterWithMedia')} ({withMediaCount})
            </button>

            {/* Rating Dropdown */}
            <div className="relative group">
              <select
                value={['5', '4', '3', '2', '1'].includes(activeFilter) ? activeFilter : ''}
                onChange={(e) => {
                  const val = e.target.value;
                  if (val) setActiveFilter(val as any);
                  else setActiveFilter('all');
                  setSelectedTag('');
                }}
                className="appearance-none pl-4 pr-8 py-2.5 rounded-full bg-secondary/40 border border-border text-xs font-bold text-foreground hover:border-[#FBB034]/30 focus:outline-none focus:border-[#FBB034] transition-all cursor-pointer"
              >
                <option value="" className="bg-card text-foreground">{t('reviews.filterRating')} ⌄</option>
                <option value="5" className="bg-card text-foreground">5 {t('reviews.starsCount')} ({ratingBreakdown['5'] || 0})</option>
                <option value="4" className="bg-card text-foreground">4 {t('reviews.starsCount')} ({ratingBreakdown['4'] || 0})</option>
                <option value="3" className="bg-card text-foreground">3 {t('reviews.starsCount')} ({ratingBreakdown['3'] || 0})</option>
                <option value="2" className="bg-card text-foreground">2 {t('reviews.starsCount')} ({ratingBreakdown['2'] || 0})</option>
                <option value="1" className="bg-card text-foreground">1 {t('reviews.starsCount')} ({ratingBreakdown['1'] || 0})</option>
              </select>
              <ChevronDown className="w-3.5 h-3.5 text-muted-foreground absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none" />
            </div>

            {/* Active Tag indicator if filtered */}
            {selectedTag && (
              <div className="flex items-center gap-1.5 px-3.5 py-2 rounded-full bg-[#FBB034]/20 border border-[#FBB034]/40 text-xs font-bold text-[#FBB034]">
                <span>{t('reviews.mention')}: {selectedTag}</span>
                <button
                  type="button"
                  onClick={() => setSelectedTag('')}
                  className="hover:text-foreground"
                >
                  <X className="w-3.5 h-3.5" />
                </button>
              </div>
            )}
          </div>

          {/* Keyword Filter Chips ("Show reviews that mention:") */}
          {tagsSummary.length > 0 && (
            <div className="pt-2">
              <p className="text-xs text-muted-foreground mb-2 font-medium">{t('reviews.mentionTitle')}</p>
              <div className="flex flex-wrap gap-2">
                {tagsSummary.map((item) => {
                  const active = selectedTag === item.tag;
                  return (
                    <button
                      key={item.tag}
                      onClick={() => {
                        setSelectedTag(active ? '' : item.tag);
                        setActiveFilter('all');
                      }}
                      className={`text-xs px-3.5 py-1.5 rounded-full border transition-all ${
                        active
                          ? 'bg-[#FBB034] text-black border-[#FBB034] font-bold shadow-md'
                          : 'bg-secondary border-border text-muted-foreground hover:border-[#FBB034]/40 hover:text-foreground'
                      }`}
                    >
                      {item.tag} ({item.count})
                    </button>
                  );
                })}
              </div>
            </div>
          )}

          {/* Sub-bar language notice */}
          <div className="flex items-center justify-between pt-2 text-[11px] text-muted-foreground">
            <div className="flex items-center gap-2">
              <Globe className="w-3.5 h-3.5 text-[#FBB034]" />
              <span>
                {showOriginal ? t('reviews.showingOriginal') : t('reviews.showingTranslated')}
              </span>
              <button
                type="button"
                onClick={() => setShowOriginal(!showOriginal)}
                className="text-[#FBB034] underline cursor-pointer hover:text-yellow-400 font-semibold"
              >
                {showOriginal ? t('reviews.showTranslated') : t('reviews.showOriginal')}
              </button>
            </div>

            {total > 0 && (
              <span className="text-muted-foreground text-[11px]">
                {reviews.length} / {total} {t('reviews.reviewsCount')}
              </span>
            )}
          </div>
        </div>

        {/* ── Reviews List ── */}
        <div className="bg-card border border-border rounded-3xl p-6 sm:p-8 shadow-md">
          {loading && reviews.length === 0 ? (
            <div className="space-y-6">
              {[...Array(3)].map((_, i) => (
                <div key={i} className="animate-pulse space-y-3 pb-6 border-b border-border/50">
                  <div className="flex items-center gap-3">
                    <div className="w-10 h-10 rounded-full bg-secondary" />
                    <div className="w-32 h-4 bg-secondary rounded" />
                  </div>
                  <div className="w-24 h-3 bg-secondary rounded" />
                  <div className="w-full h-12 bg-secondary/60 rounded" />
                </div>
              ))}
            </div>
          ) : reviews.length === 0 ? (
            <div className="text-center py-16">
              <div className="w-16 h-16 mx-auto mb-4 rounded-2xl bg-secondary flex items-center justify-center border border-border">
                <MessageSquare className="w-8 h-8 text-muted-foreground" />
              </div>
              <h3 className="text-lg font-bold text-foreground mb-1">{t('reviews.noReviews')}</h3>
              <p className="text-xs text-muted-foreground mb-6 max-w-md mx-auto">
                {t('reviews.noReviewsDesc')}
              </p>
              <button
                onClick={() => {
                  setActiveFilter('all');
                  setSelectedTag('');
                  setSearchQuery('');
                }}
                className="px-6 py-2.5 rounded-xl bg-secondary border border-border text-foreground text-xs font-bold hover:bg-secondary/80 hover:border-[#FBB034]/40 transition-all"
              >
                {t('reviews.resetFilters')}
              </button>
            </div>
          ) : (
            <div className="divide-y divide-border">
              {reviews.map((review) => (
                <AlibabaReviewCard
                  key={review.id}
                  review={review}
                  onOpenMedia={handleOpenMediaModal}
                  onVote={handleVoteHelpful}
                  isVoted={votedReviewIds.has(review.id)}
                  formatPrice={formatPrice}
                  t={t}
                />
              ))}

              {/* Load More & Pagination Controls (5 per page) */}
              {reviews.length < total && (
                <div className="text-center pt-8 pb-2 space-y-3">
                  <button
                    onClick={() => {
                      const nextPage = page + 1;
                      setPage(nextPage);
                      loadReviews(nextPage);
                    }}
                    disabled={loading}
                    className="w-full sm:w-auto px-8 py-3.5 rounded-2xl bg-[#FBB034]/10 border border-[#FBB034]/30 text-[#FBB034] hover:bg-[#FBB034] hover:text-black transition-all text-xs font-bold disabled:opacity-50 shadow-md flex items-center justify-center gap-2 mx-auto"
                  >
                    {loading ? (
                      <>
                        <div className="w-3.5 h-3.5 border-2 border-current border-t-transparent rounded-full animate-spin" />
                        <span>{t('reviews.loadingMore')}</span>
                      </>
                    ) : (
                      <span>{t('reviews.loadMore')} ({total - reviews.length} {t('reviews.remaining')})</span>
                    )}
                  </button>
                  <p className="text-[11px] text-muted-foreground">
                    {reviews.length} / {total} {t('reviews.reviewsCount')} • 5 per load
                  </p>
                </div>
              )}
            </div>
          )}
        </div>
      </div>

      {/* ── Alibaba Split Screen Media Modal ── */}
      <ReviewMediaModal
        isOpen={mediaModalOpen}
        reviews={reviews}
        initialReviewId={modalInitialReviewId}
        initialMediaIndex={modalInitialMediaIndex}
        onClose={() => setMediaModalOpen(false)}
        onVoteHelpful={handleVoteHelpful}
        votedReviewIds={votedReviewIds}
        currency={currency}
        exchangeRate={exchangeRate}
      />

      {/* ── Submit Review Modal ── */}
      <AnimatePresence>
        {submitModalOpen && (
          <SubmitReviewModal
            token={token}
            onClose={() => setSubmitModalOpen(false)}
            onSuccess={() => {
              setTimeout(() => {
                setPage(0);
                loadReviews(0, true);
                setSubmitModalOpen(false);
              }, 800);
            }}
          />
        )}
      </AnimatePresence>
    </div>
  );
}
