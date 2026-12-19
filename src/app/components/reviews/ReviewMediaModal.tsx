import React, { useState, useEffect } from 'react';
import { motion, AnimatePresence } from 'motion/react';
import { X, ChevronLeft, ChevronRight, ThumbsUp, Star, Play, ShoppingBag, ArrowRight } from 'lucide-react';
import { Link } from 'react-router';
import { ReviewItem, ReviewMedia } from '../../types/review';
import { useLanguage } from '../../context/language-context';
import { getAbsoluteUrl } from '../../utils/url';

interface ReviewMediaModalProps {
    isOpen: boolean;
    reviews: ReviewItem[];
    initialReviewId: number;
    initialMediaIndex?: number;
    onClose: () => void;
    onVoteHelpful?: (reviewId: number) => void;
    votedReviewIds?: Set<number>;
    currency?: string;
    exchangeRate?: number;
}

export function ReviewMediaModal({
    isOpen,
    reviews,
    initialReviewId,
    initialMediaIndex = 0,
    onClose,
    onVoteHelpful,
    votedReviewIds = new Set(),
    currency = 'TZS',
    exchangeRate = 2500,
}: ReviewMediaModalProps) {
    const { t } = useLanguage();
    // Only reviews with media
    const mediaReviews = reviews.filter((r) => r.media && r.media.length > 0);
    
    const [currentReviewIndex, setCurrentReviewIndex] = useState(0);
    const [currentMediaIndex, setCurrentMediaIndex] = useState(0);

    useEffect(() => {
        if (!isOpen) return;
        const revIdx = mediaReviews.findIndex((r) => r.id === initialReviewId);
        if (revIdx !== -1) {
            setCurrentReviewIndex(revIdx);
            setCurrentMediaIndex(Math.min(initialMediaIndex, (mediaReviews[revIdx].media.length - 1) || 0));
        } else if (mediaReviews.length > 0) {
            setCurrentReviewIndex(0);
            setCurrentMediaIndex(0);
        }
    }, [isOpen, initialReviewId, initialMediaIndex, mediaReviews.length]);

    // Handle ESC key and arrows
    useEffect(() => {
        if (!isOpen) return;
        const handleKeyDown = (e: KeyboardEvent) => {
            if (e.key === 'Escape') onClose();
            if (e.key === 'ArrowLeft') handlePrevMedia();
            if (e.key === 'ArrowRight') handleNextMedia();
        };
        window.addEventListener('keydown', handleKeyDown);
        return () => window.removeEventListener('keydown', handleKeyDown);
    }, [isOpen, currentReviewIndex, currentMediaIndex, mediaReviews]);

    if (!isOpen || mediaReviews.length === 0) return null;

    const currentReview = mediaReviews[currentReviewIndex];
    if (!currentReview) return null;

    const currentMedia: ReviewMedia | undefined = currentReview.media[currentMediaIndex] || currentReview.media[0];

    const handlePrevMedia = () => {
        if (currentMediaIndex > 0) {
            setCurrentMediaIndex(currentMediaIndex - 1);
        } else if (currentReviewIndex > 0) {
            const prevRev = mediaReviews[currentReviewIndex - 1];
            setCurrentReviewIndex(currentReviewIndex - 1);
            setCurrentMediaIndex(prevRev.media.length - 1);
        }
    };

    const handleNextMedia = () => {
        if (currentMediaIndex < currentReview.media.length - 1) {
            setCurrentMediaIndex(currentMediaIndex + 1);
        } else if (currentReviewIndex < mediaReviews.length - 1) {
            setCurrentReviewIndex(currentReviewIndex + 1);
            setCurrentMediaIndex(0);
        }
    };

    const hasPrev = currentMediaIndex > 0 || currentReviewIndex > 0;
    const hasNext = currentMediaIndex < currentReview.media.length - 1 || currentReviewIndex < mediaReviews.length - 1;

    // Helper for flag emojis from country code
    const getCountryFlag = (code: string) => {
        if (!code || code.length !== 2) return '🇹🇿';
        const codePoints = code
            .toUpperCase()
            .split('')
            .map((char) => 127397 + char.charCodeAt(0));
        return String.fromCodePoint(...codePoints);
    };

    const formatPrice = (tzs: number, usd: number) => {
        if (currency === 'USD') {
            return `$${Number(usd || 0).toLocaleString()}`;
        }
        return `TZS ${Number(tzs || 0).toLocaleString()}`;
    };

    const isVoted = votedReviewIds.has(currentReview.id);

    return (
        <AnimatePresence>
            <div className="fixed inset-0 z-[150] flex items-center justify-center p-2 sm:p-4 md:p-6 bg-black/90 backdrop-blur-md">
                {/* Backdrop Click */}
                <div className="absolute inset-0" onClick={onClose} />

                {/* Close Button Top-Right of Screen */}
                <button
                    onClick={onClose}
                    className="absolute top-4 right-4 z-[160] p-2.5 rounded-full bg-black/60 hover:bg-black/90 text-white hover:text-[#FBB034] transition-all border border-white/20 shadow-xl"
                    title="Close (Esc)"
                >
                    <X className="w-6 h-6" />
                </button>

                {/* ── Modal Container (Split Screen) ── */}
                <motion.div
                    initial={{ opacity: 0, scale: 0.95 }}
                    animate={{ opacity: 1, scale: 1 }}
                    exit={{ opacity: 0, scale: 0.95 }}
                    transition={{ duration: 0.2 }}
                    className="relative z-[155] w-full max-w-6xl h-[92vh] max-h-[850px] bg-card border border-border rounded-3xl overflow-hidden shadow-2xl flex flex-col text-foreground"
                    onClick={(e) => e.stopPropagation()}
                >
                    {/* Inner Split Layout: Left Media Gallery, Right Details */}
                    <div className="flex-1 flex flex-col md:flex-row min-h-0 overflow-hidden">
                        
                        {/* ── Left Column: Media Stage (Alibaba Style) ── */}
                        <div className="relative flex-1 bg-black flex items-center justify-center min-h-[300px] md:min-h-0 p-4 select-none">
                            {currentMedia?.type === 'video' ? (
                                <video
                                    key={currentMedia?.url}
                                    src={getAbsoluteUrl(currentMedia?.url)}
                                    controls
                                    autoPlay
                                    className="max-h-full max-w-full object-contain"
                                />
                            ) : (
                                <img
                                    key={currentMedia?.url}
                                    src={getAbsoluteUrl(currentMedia?.url)}
                                    alt="Review media"
                                    onError={(e) => {
                                        (e.target as HTMLElement).style.opacity = '0.5';
                                    }}
                                    className="max-h-full max-w-full object-contain transition-transform duration-300"
                                />
                            )}

                            {/* Chevron Prev */}
                            {hasPrev && (
                                <button
                                    onClick={handlePrevMedia}
                                    className="absolute left-4 top-1/2 -translate-y-1/2 w-11 h-11 rounded-full bg-black/60 hover:bg-black/90 border border-white/20 flex items-center justify-center text-white shadow-xl hover:scale-110 active:scale-95 transition-all"
                                    title="Previous (Left Arrow)"
                                >
                                    <ChevronLeft className="w-6 h-6" />
                                </button>
                            )}

                            {/* Chevron Next */}
                            {hasNext && (
                                <button
                                    onClick={handleNextMedia}
                                    className="absolute right-4 top-1/2 -translate-y-1/2 w-11 h-11 rounded-full bg-black/60 hover:bg-black/90 border border-white/20 flex items-center justify-center text-white shadow-xl hover:scale-110 active:scale-95 transition-all"
                                    title="Next (Right Arrow)"
                                >
                                    <ChevronRight className="w-6 h-6" />
                                </button>
                            )}

                            {/* Media counter indicator */}
                            <div className="absolute bottom-4 left-1/2 -translate-x-1/2 px-3 py-1 rounded-full bg-black/70 border border-white/10 text-xs text-white/80 backdrop-blur-sm">
                                {currentMediaIndex + 1} / {currentReview.media.length}
                            </div>
                        </div>

                        {/* ── Right Column: Review Details ── */}
                        <div className="w-full md:w-[420px] lg:w-[460px] bg-card flex flex-col border-t md:border-t-0 md:border-l border-border overflow-y-auto p-6 space-y-5 text-foreground">
                            {/* Reviewer Profile */}
                            <div className="flex items-center gap-3.5">
                                <div className="w-11 h-11 rounded-full bg-gradient-to-br from-[#3b82f6] to-[#1d4ed8] text-white flex items-center justify-center font-bold text-lg shadow-md flex-shrink-0">
                                    {currentReview.customer_picture ? (
                                        <img
                                            src={getAbsoluteUrl(currentReview.customer_picture)}
                                            alt={currentReview.customer_name}
                                            className="w-full h-full rounded-full object-cover"
                                        />
                                    ) : (
                                        currentReview.customer_name.charAt(0).toUpperCase()
                                    )}
                                </div>
                                <div className="flex-1 min-w-0">
                                    <div className="flex items-center gap-2">
                                        <p className="font-bold text-foreground text-base truncate">
                                            {currentReview.masked_name || currentReview.customer_name}
                                        </p>
                                        <span className="text-base" title={currentReview.country_name}>
                                            {getCountryFlag(currentReview.country_code)}
                                        </span>
                                        <span className="text-xs text-muted-foreground truncate">
                                            {currentReview.country_name}
                                        </span>
                                    </div>
                                    <p className="text-xs text-muted-foreground mt-0.5">
                                        {new Date(currentReview.created_at).toLocaleDateString('en-US', {
                                            month: 'short',
                                            day: 'numeric',
                                            year: 'numeric',
                                        })}
                                    </p>
                                </div>
                            </div>

                            {/* Star Rating & Attribute */}
                            <div className="space-y-1.5">
                                <div className="flex items-center gap-1">
                                    {[1, 2, 3, 4, 5].map((star) => (
                                        <Star
                                            key={star}
                                            className={`w-4 h-4 ${
                                                currentReview.rating >= star
                                                    ? 'fill-[#FBB034] text-[#FBB034]'
                                                    : 'text-muted-foreground/30'
                                            }`}
                                        />
                                    ))}
                                </div>
                                {currentReview.variation && (
                                    <p className="text-xs font-medium text-muted-foreground">
                                        {currentReview.variation}
                                    </p>
                                )}
                            </div>

                            {/* Review Content */}
                            <div className="text-sm text-foreground/90 leading-relaxed font-normal whitespace-pre-line">
                                {currentReview.message}
                            </div>

                            {/* Media Thumbnails Strip */}
                            {currentReview.media.length > 0 && (
                                <div>
                                    <p className="text-xs font-semibold text-muted-foreground mb-2 uppercase tracking-wider">
                                        {t('reviews.filterWithMedia')} ({currentReview.media.length})
                                    </p>
                                    <div className="flex flex-wrap gap-2.5">
                                        {currentReview.media.map((med, idx) => (
                                            <button
                                                key={idx}
                                                onClick={() => setCurrentMediaIndex(idx)}
                                                className={`relative w-14 h-14 rounded-xl overflow-hidden border-2 transition-all group ${
                                                    idx === currentMediaIndex
                                                        ? 'border-[#FBB034] scale-105 shadow-[0_0_12px_rgba(251,176,52,0.4)]'
                                                        : 'border-border hover:border-border/80 opacity-70 hover:opacity-100'
                                                }`}
                                            >
                                                {med.type === 'video' ? (
                                                    <div className="w-full h-full bg-slate-800 flex items-center justify-center">
                                                        <Play className="w-5 h-5 text-[#FBB034] fill-[#FBB034]" />
                                                    </div>
                                                ) : (
                                                    <img
                                                        src={getAbsoluteUrl(med.thumbnail || med.url)}
                                                        alt="Thumbnail"
                                                        className="w-full h-full object-cover"
                                                    />
                                                )}
                                                {med.type === 'video' && (
                                                    <span className="absolute bottom-0.5 right-0.5 p-0.5 rounded bg-black/80 text-[9px] text-[#FBB034]">
                                                        VID
                                                    </span>
                                                )}
                                            </button>
                                        ))}
                                    </div>
                                </div>
                            )}

                            {/* Tags */}
                            {currentReview.tags && currentReview.tags.length > 0 && (
                                <div className="flex flex-wrap gap-1.5 pt-1">
                                    {currentReview.tags.map((tagItem, idx) => (
                                        <span
                                            key={idx}
                                            className="text-[11px] px-2.5 py-1 rounded-full bg-secondary border border-border text-muted-foreground"
                                        >
                                            ✓ {tagItem}
                                        </span>
                                    ))}
                                </div>
                            )}

                            {/* Supplier's Reply */}
                            {currentReview.supplier_reply && (
                                <div className="rounded-2xl bg-secondary/40 border border-border p-4 space-y-2">
                                    <div className="flex items-center gap-2">
                                        <span className="w-2 h-2 rounded-full bg-emerald-400" />
                                        <p className="text-xs font-bold text-[#FBB034] uppercase tracking-wider">
                                            Supplier's reply:
                                        </p>
                                    </div>
                                    <p className="text-xs text-foreground/80 leading-relaxed italic">
                                        "{currentReview.supplier_reply}"
                                    </p>
                                </div>
                            )}

                            {/* Action Row: Helpful Vote */}
                            <div className="pt-2">
                                <button
                                    onClick={() => onVoteHelpful?.(currentReview.id)}
                                    className={`inline-flex items-center gap-2 px-4 py-2 rounded-xl text-xs font-bold border transition-all ${
                                        isVoted
                                            ? 'bg-[#FBB034]/20 border-[#FBB034] text-[#FBB034]'
                                            : 'bg-secondary border-border text-muted-foreground hover:text-foreground hover:border-[#FBB034]/40'
                                    }`}
                                >
                                    <ThumbsUp className={`w-3.5 h-3.5 ${isVoted ? 'fill-[#FBB034]' : ''}`} />
                                    <span>{t('reviews.helpful')} ({currentReview.helpful_count})</span>
                                </button>
                            </div>

                            {/* Purchased Item Box */}
                            {currentReview.product && (
                                <div className="pt-3 border-t border-border space-y-2">
                                    <p className="text-xs font-bold text-muted-foreground uppercase tracking-wider">
                                        {t('reviews.selectProduct')}
                                    </p>
                                    <Link
                                        to={`/products/${currentReview.product.slug || currentReview.product.id}`}
                                        onClick={onClose}
                                        className="group flex items-center gap-3 p-3 rounded-2xl bg-secondary/30 border border-border hover:border-[#FBB034]/40 hover:bg-secondary/60 transition-all"
                                    >
                                        <div className="w-12 h-12 rounded-xl bg-secondary overflow-hidden flex-shrink-0 border border-border flex items-center justify-center p-1">
                                            {currentReview.product.image_url ? (
                                                <img
                                                    src={getAbsoluteUrl(currentReview.product.image_url)}
                                                    alt={currentReview.product.name}
                                                    className="w-full h-full object-contain group-hover:scale-105 transition-transform"
                                                />
                                            ) : (
                                                <ShoppingBag className="w-6 h-6 text-muted-foreground" />
                                            )}
                                        </div>
                                        <div className="flex-1 min-w-0">
                                            <p className="text-xs font-semibold text-foreground truncate group-hover:text-[#FBB034] transition-colors">
                                                {currentReview.product.name}
                                            </p>
                                            <p className="text-xs font-bold text-[#FBB034] mt-0.5">
                                                {formatPrice(
                                                    currentReview.product.price_tzs,
                                                    currentReview.product.price_usd
                                                )}
                                            </p>
                                        </div>
                                        <span className="text-xs font-bold text-[#FBB034] inline-flex items-center gap-1 group-hover:translate-x-0.5 transition-transform flex-shrink-0">
                                            {t('common.viewDetails')} <ArrowRight className="w-3 h-3" />
                                        </span>
                                    </Link>
                                </div>
                            )}
                        </div>
                    </div>
                </motion.div>
            </div>
        </AnimatePresence>
    );
}
