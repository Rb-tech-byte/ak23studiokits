import { useState, useEffect, useCallback } from 'react';
import { motion, AnimatePresence } from 'motion/react';
import {
  Star, CheckCircle2, EyeOff, Trash2, Eye, Edit3, X, Copy,
  Link2, Plus, RefreshCw, Clock, MessageSquare, TrendingUp, Filter,
  ChevronDown, Save, AlertCircle
} from 'lucide-react';
import api from '../../services/api';

interface Review {
  id: number;
  customer_name: string;
  customer_picture: string | null;
  product_photo: string | null;
  message: string;
  rating: number;
  status: 'pending' | 'approved' | 'hidden';
  created_at: string;
}

const STATUS_COLORS: Record<string, string> = {
  pending:  'bg-yellow-500/15 text-yellow-400 border-yellow-500/20',
  approved: 'bg-emerald-500/15 text-emerald-400 border-emerald-500/20',
  hidden:   'bg-slate-500/15 text-slate-400 border-slate-500/20',
};

function StarDisplay({ value }: { value: number }) {
  return (
    <div className="flex gap-0.5">
      {[1,2,3,4,5].map(s => (
        <Star key={s} className={`h-3 w-3 ${s <= value ? 'fill-[#FBB034] text-[#FBB034]' : 'text-white/10'}`} />
      ))}
    </div>
  );
}

/* ─── Edit Modal ─── */
function EditModal({ review, onClose, onSaved }: { review: Review; onClose: () => void; onSaved: () => void }) {
  const [form, setForm] = useState({ customer_name: review.customer_name, message: review.message, rating: review.rating, status: review.status });
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState('');

  const save = async () => {
    setError('');
    setLoading(true);
    const res = await api.reviews.admin.update(review.id, { action: 'update', ...form });
    setLoading(false);
    if (res.success) { onSaved(); onClose(); }
    else setError(res.message || 'Update failed');
  };

  return (
    <motion.div
      initial={{ opacity: 0 }} animate={{ opacity: 1 }} exit={{ opacity: 0 }}
      className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/70 backdrop-blur-sm"
      onClick={e => e.target === e.currentTarget && onClose()}
    >
      <motion.div
        initial={{ scale: 0.95 }} animate={{ scale: 1 }} exit={{ scale: 0.95 }}
        className="w-full max-w-lg bg-slate-900 border border-white/10 rounded-[2rem] p-8 shadow-2xl"
      >
        <div className="flex items-center justify-between mb-6">
          <h3 className="text-xl font-black text-white">Edit Review #{review.id}</h3>
          <button onClick={onClose} className="p-2 rounded-xl hover:bg-white/5 transition-all">
            <X className="h-5 w-5 text-white/40" />
          </button>
        </div>

        {error && (
          <div className="mb-4 p-3 rounded-xl bg-red-500/10 border border-red-500/20 flex items-center gap-2 text-sm text-red-400">
            <AlertCircle className="h-4 w-4" /> {error}
          </div>
        )}

        <div className="space-y-4">
          <div>
            <label className="text-xs text-white/30 uppercase tracking-widest font-bold block mb-1.5">Customer Name</label>
            <input
              type="text" value={form.customer_name}
              onChange={e => setForm(f => ({ ...f, customer_name: e.target.value }))}
              className="w-full px-4 py-3 rounded-2xl bg-white/5 border border-white/10 text-white text-sm focus:outline-none focus:border-[#FBB034]/50 transition-all"
            />
          </div>
          <div>
            <label className="text-xs text-white/30 uppercase tracking-widest font-bold block mb-1.5">Message</label>
            <textarea
              value={form.message} rows={4}
              onChange={e => setForm(f => ({ ...f, message: e.target.value }))}
              className="w-full px-4 py-3 rounded-2xl bg-white/5 border border-white/10 text-white text-sm focus:outline-none focus:border-[#FBB034]/50 transition-all resize-none"
            />
          </div>
          <div className="grid grid-cols-2 gap-4">
            <div>
              <label className="text-xs text-white/30 uppercase tracking-widest font-bold block mb-1.5">Rating</label>
              <select
                value={form.rating}
                onChange={e => setForm(f => ({ ...f, rating: Number(e.target.value) }))}
                className="w-full px-4 py-3 rounded-2xl bg-white/5 border border-white/10 text-white text-sm focus:outline-none focus:border-[#FBB034]/50 transition-all"
              >
                {[5,4,3,2,1].map(r => <option key={r} value={r} className="bg-slate-900">{r} Star{r !== 1 ? 's' : ''}</option>)}
              </select>
            </div>
            <div>
              <label className="text-xs text-white/30 uppercase tracking-widest font-bold block mb-1.5">Status</label>
              <select
                value={form.status}
                onChange={e => setForm(f => ({ ...f, status: e.target.value as any }))}
                className="w-full px-4 py-3 rounded-2xl bg-white/5 border border-white/10 text-white text-sm focus:outline-none focus:border-[#FBB034]/50 transition-all"
              >
                <option value="pending" className="bg-slate-900">Pending</option>
                <option value="approved" className="bg-slate-900">Approved</option>
                <option value="hidden" className="bg-slate-900">Hidden</option>
              </select>
            </div>
          </div>
        </div>

        <div className="flex gap-3 mt-6">
          <button onClick={onClose} className="flex-1 py-3 rounded-2xl border border-white/10 text-white/50 hover:bg-white/5 transition-all text-sm font-bold">Cancel</button>
          <button
            onClick={save} disabled={loading}
            className="flex-1 py-3 rounded-2xl bg-[#FBB034] text-black font-black text-sm hover:bg-yellow-400 transition-all disabled:opacity-50 flex items-center justify-center gap-2"
          >
            {loading ? <RefreshCw className="h-4 w-4 animate-spin" /> : <Save className="h-4 w-4" />}
            {loading ? 'Saving...' : 'Save Changes'}
          </button>
        </div>
      </motion.div>
    </motion.div>
  );
}

/* ─── Reply Modal (Supplier Reply) ─── */
function ReplyModal({ review, onClose, onSaved }: { review: any; onClose: () => void; onSaved: () => void }) {
  const [reply, setReply] = useState(review.supplier_reply || '');
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState('');

  const saveReply = async () => {
    setError('');
    setLoading(true);
    const res = await api.reviews.admin.reply(review.id, reply);
    setLoading(false);
    if (res.success) {
      onSaved();
      onClose();
    } else {
      setError(res.message || 'Failed to save reply');
    }
  };

  return (
    <motion.div
      initial={{ opacity: 0 }} animate={{ opacity: 1 }} exit={{ opacity: 0 }}
      className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/70 backdrop-blur-sm"
      onClick={e => e.target === e.currentTarget && onClose()}
    >
      <motion.div
        initial={{ scale: 0.95 }} animate={{ scale: 1 }} exit={{ scale: 0.95 }}
        className="w-full max-w-lg bg-slate-900 border border-white/10 rounded-[2rem] p-8 shadow-2xl"
      >
        <div className="flex items-center justify-between mb-4">
          <div>
            <span className="text-xs font-bold text-[#FBB034] uppercase tracking-wider">Store Response</span>
            <h3 className="text-xl font-black text-white">Supplier Reply</h3>
          </div>
          <button onClick={onClose} className="p-2 rounded-xl hover:bg-white/5 transition-all">
            <X className="h-5 w-5 text-white/40" />
          </button>
        </div>

        <div className="p-3.5 mb-4 rounded-2xl bg-white/5 border border-white/10 text-xs text-white/70 italic">
          "{review.message}" — <span className="font-bold text-white not-italic">{review.customer_name}</span>
        </div>

        {error && (
          <div className="mb-4 p-3 rounded-xl bg-red-500/10 border border-red-500/20 flex items-center gap-2 text-sm text-red-400">
            <AlertCircle className="h-4 w-4" /> {error}
          </div>
        )}

        <div className="space-y-4">
          <div>
            <label className="text-xs text-white/40 uppercase tracking-widest font-bold block mb-1.5">
              Official Store Reply
            </label>
            <textarea
              value={reply}
              rows={4}
              onChange={e => setReply(e.target.value)}
              placeholder="Thank you for your review! We are glad you love the studio kit..."
              className="w-full px-4 py-3 rounded-2xl bg-white/5 border border-white/10 text-white text-sm focus:outline-none focus:border-[#FBB034]/50 transition-all resize-none"
            />
          </div>
        </div>

        <div className="flex gap-3 mt-6">
          <button onClick={onClose} className="flex-1 py-3 rounded-2xl border border-white/10 text-white/50 hover:bg-white/5 transition-all text-sm font-bold">
            Cancel
          </button>
          <button
            onClick={saveReply}
            disabled={loading}
            className="flex-1 py-3 rounded-2xl bg-[#FBB034] text-black font-black text-sm hover:bg-yellow-400 transition-all disabled:opacity-50 flex items-center justify-center gap-2"
          >
            {loading ? <RefreshCw className="h-4 w-4 animate-spin" /> : <Save className="h-4 w-4" />}
            {loading ? 'Saving...' : 'Save Reply'}
          </button>
        </div>
      </motion.div>
    </motion.div>
  );
}
function AddModal({ onClose, onAdded }: { onClose: () => void; onAdded: () => void }) {
  const [form, setForm] = useState({ customer_name: '', message: '', rating: 5, status: 'approved' as any });
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState('');

  const save = async () => {
    setError('');
    if (!form.customer_name.trim() || !form.message.trim()) {
      setError('Name and message are required');
      return;
    }
    setLoading(true);
    const res = await api.reviews.admin.create(form);
    setLoading(false);
    if (res.success) { onAdded(); onClose(); }
    else setError(res.message || 'Failed to create review');
  };

  return (
    <motion.div
      initial={{ opacity: 0 }} animate={{ opacity: 1 }} exit={{ opacity: 0 }}
      className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/70 backdrop-blur-sm"
      onClick={e => e.target === e.currentTarget && onClose()}
    >
      <motion.div
        initial={{ scale: 0.95 }} animate={{ scale: 1 }} exit={{ scale: 0.95 }}
        className="w-full max-w-lg bg-slate-900 border border-white/10 rounded-[2rem] p-8 shadow-2xl"
      >
        <div className="flex items-center justify-between mb-6">
          <h3 className="text-xl font-black text-white">Add New Review</h3>
          <button onClick={onClose} className="p-2 rounded-xl hover:bg-white/5 transition-all">
            <X className="h-5 w-5 text-white/40" />
          </button>
        </div>

        {error && (
          <div className="mb-4 p-3 rounded-xl bg-red-500/10 border border-red-500/20 flex items-center gap-2 text-sm text-red-400">
            <AlertCircle className="h-4 w-4" /> {error}
          </div>
        )}

        <div className="space-y-4">
          <div>
            <label className="text-xs text-white/30 uppercase tracking-widest font-bold block mb-1.5">Customer Name *</label>
            <input
              type="text" value={form.customer_name}
              onChange={e => setForm(f => ({ ...f, customer_name: e.target.value }))}
              className="w-full px-4 py-3 rounded-2xl bg-white/5 border border-white/10 text-white text-sm focus:outline-none focus:border-[#FBB034]/50 transition-all"
            />
          </div>
          <div>
            <label className="text-xs text-white/30 uppercase tracking-widest font-bold block mb-1.5">Message *</label>
            <textarea
              value={form.message} rows={4}
              onChange={e => setForm(f => ({ ...f, message: e.target.value }))}
              className="w-full px-4 py-3 rounded-2xl bg-white/5 border border-white/10 text-white text-sm focus:outline-none focus:border-[#FBB034]/50 transition-all resize-none"
            />
          </div>
          <div className="grid grid-cols-2 gap-4">
            <div>
              <label className="text-xs text-white/30 uppercase tracking-widest font-bold block mb-1.5">Rating</label>
              <select
                value={form.rating}
                onChange={e => setForm(f => ({ ...f, rating: Number(e.target.value) }))}
                className="w-full px-4 py-3 rounded-2xl bg-white/5 border border-white/10 text-white text-sm focus:outline-none focus:border-[#FBB034]/50 transition-all"
              >
                {[5,4,3,2,1].map(r => <option key={r} value={r} className="bg-slate-900">{r} Star{r !== 1 ? 's' : ''}</option>)}
              </select>
            </div>
            <div>
              <label className="text-xs text-white/30 uppercase tracking-widest font-bold block mb-1.5">Status</label>
              <select
                value={form.status}
                onChange={e => setForm(f => ({ ...f, status: e.target.value as any }))}
                className="w-full px-4 py-3 rounded-2xl bg-white/5 border border-white/10 text-white text-sm focus:outline-none focus:border-[#FBB034]/50 transition-all"
              >
                <option value="pending" className="bg-slate-900">Pending</option>
                <option value="approved" className="bg-slate-900">Approved</option>
                <option value="hidden" className="bg-slate-900">Hidden</option>
              </select>
            </div>
          </div>
        </div>

        <div className="flex gap-3 mt-6">
          <button onClick={onClose} className="flex-1 py-3 rounded-2xl border border-white/10 text-white/50 hover:bg-white/5 transition-all text-sm font-bold">Cancel</button>
          <button
            onClick={save} disabled={loading}
            className="flex-1 py-3 rounded-2xl bg-[#FBB034] text-black font-black text-sm hover:bg-yellow-400 transition-all disabled:opacity-50 flex items-center justify-center gap-2"
          >
            {loading ? <RefreshCw className="h-4 w-4 animate-spin" /> : <Save className="h-4 w-4" />}
            {loading ? 'Adding...' : 'Add Review'}
          </button>
        </div>
      </motion.div>
    </motion.div>
  );
}

/* ─── Main Admin Reviews Page ─── */
export function AdminReviews() {
  const [reviews, setReviews] = useState<Review[]>([]);
  const [counts, setCounts] = useState<Record<string, number>>({ all: 0, pending: 0, approved: 0, hidden: 0 });
  const [total, setTotal] = useState(0);
  const [loading, setLoading] = useState(true);
  const [filterStatus, setFilterStatus] = useState('all');
  const [editReview, setEditReview] = useState<Review | null>(null);
  const [replyReview, setReplyReview] = useState<any | null>(null);
  const [showAddModal, setShowAddModal] = useState(false);
  const [actionLoading, setActionLoading] = useState<number | null>(null);
  const [toast, setToast] = useState<{ type: 'success' | 'error'; text: string } | null>(null);

  // Shareable link state
  const [linkLabel, setLinkLabel] = useState('');
  const [generatedLink, setGeneratedLink] = useState('');
  const [linkLoading, setLinkLoading] = useState(false);
  const [showLinkPanel, setShowLinkPanel] = useState(false);

  const showToast = (type: 'success' | 'error', text: string) => {
    setToast({ type, text });
    setTimeout(() => setToast(null), 4000);
  };

  const load = useCallback(async () => {
    setLoading(true);
    try {
      const res = await api.reviews.admin.getAll(filterStatus);
      if (res && res.success) {
        setReviews(Array.isArray(res.data) ? res.data : []);
        setTotal(Number(res.total ?? (res as any).metadata?.total ?? 0));
        const rawCounts = res.counts || (res as any).metadata?.counts || {};
        setCounts(rawCounts && typeof rawCounts === 'object' ? rawCounts : {});
      } else {
        setReviews([]);
        setTotal(0);
        setCounts({ all: 0, pending: 0, approved: 0, hidden: 0 });
      }
    } catch {
      setReviews([]);
      setTotal(0);
      setCounts({ all: 0, pending: 0, approved: 0, hidden: 0 });
    } finally {
      setLoading(false);
    }
  }, [filterStatus]);

  useEffect(() => { load(); }, [load]);

  const action = async (id: number, act: string) => {
    setActionLoading(id);
    const res = await api.reviews.admin.update(id, { action: act });
    setActionLoading(null);
    if (res.success) { showToast('success', res.message); load(); }
    else showToast('error', res.message || 'Action failed');
  };

  const deleteReview = async (id: number) => {
    if (!confirm('Delete this review? This cannot be undone.')) return;
    setActionLoading(id);
    const res = await api.reviews.admin.delete(id);
    setActionLoading(null);
    if (res.success) { showToast('success', 'Review deleted'); load(); }
    else showToast('error', res.message || 'Delete failed');
  };

  const generateLink = async () => {
    setLinkLoading(true);
    const res = await api.reviews.admin.generateLink(linkLabel || 'Customer Review');
    setLinkLoading(false);
    if (res.success) {
      setGeneratedLink(res.share_url);
      showToast('success', 'Shareable link generated!');
    } else {
      showToast('error', 'Failed to generate link');
    }
  };

  const copyLink = () => {
    navigator.clipboard.writeText(generatedLink);
    showToast('success', 'Link copied to clipboard!');
  };

  const safeCounts: Record<string, number> = counts || {};
  const totalAllCount = typeof safeCounts.all === 'number'
    ? safeCounts.all
    : (total || Object.entries(safeCounts)
        .filter(([k]) => k !== 'all')
        .reduce((a, [, b]) => a + (typeof b === 'number' ? b : 0), 0));

  const tabs = [
    { key: 'all',      label: 'All',      count: totalAllCount },
    { key: 'pending',  label: 'Pending',  count: safeCounts.pending || 0 },
    { key: 'approved', label: 'Approved', count: safeCounts.approved || 0 },
    { key: 'hidden',   label: 'Hidden',   count: safeCounts.hidden || 0 },
  ];

  return (
    <div className="max-w-7xl mx-auto space-y-6 animate-in fade-in duration-500 pb-20">
      {/* Toast */}
      <AnimatePresence>
        {toast && (
          <motion.div
            initial={{ opacity: 0, y: -20 }} animate={{ opacity: 1, y: 0 }} exit={{ opacity: 0, y: -20 }}
            className={`fixed top-6 right-6 z-50 flex items-center gap-3 px-5 py-3 rounded-2xl border shadow-2xl text-sm font-bold ${
              toast.type === 'success' ? 'bg-emerald-500/10 border-emerald-500/20 text-emerald-400' : 'bg-red-500/10 border-red-500/20 text-red-400'
            }`}
          >
            {toast.type === 'success' ? <CheckCircle2 className="h-4 w-4" /> : <AlertCircle className="h-4 w-4" />}
            {toast.text}
          </motion.div>
        )}
      </AnimatePresence>

      {/* Header */}
      <div className="flex flex-col md:flex-row md:items-end justify-between gap-4">
        <div>
          <h2 className="text-4xl font-extrabold text-white tracking-tight">Manage Reviews</h2>
          <p className="text-slate-400 mt-2">Approve, edit, and manage customer testimonials</p>
        </div>
        <div className="flex flex-wrap gap-3">
          <button
            onClick={() => setShowAddModal(true)}
            className="flex items-center gap-2 px-4 py-2.5 rounded-2xl bg-[#FBB034] text-black hover:bg-yellow-400 transition-all text-sm font-bold shadow-[0_0_20px_rgba(251,176,52,0.3)]"
          >
            <Plus className="h-4 w-4" />
            Add Review
          </button>
          <button
            onClick={() => setShowLinkPanel(!showLinkPanel)}
            className="flex items-center gap-2 px-4 py-2.5 rounded-2xl bg-[#FBB034]/10 border border-[#FBB034]/20 text-[#FBB034] hover:bg-[#FBB034]/20 transition-all text-sm font-bold"
          >
            <Link2 className="h-4 w-4" />
            Generate Link
          </button>
          <button
            onClick={load}
            className="flex items-center gap-2 px-4 py-2.5 rounded-2xl bg-white/5 border border-white/10 text-white/60 hover:bg-white/10 transition-all text-sm font-bold"
          >
            <RefreshCw className={`h-4 w-4 ${loading ? 'animate-spin' : ''}`} />
            Refresh
          </button>
        </div>
      </div>

      {/* Stats Cards */}
      <div className="grid grid-cols-2 lg:grid-cols-4 gap-4">
        {[
          { label: 'Total Reviews', value: total, icon: MessageSquare, color: 'text-blue-400', bg: 'bg-blue-500/10' },
          { label: 'Pending',       value: safeCounts.pending || 0, icon: Clock, color: 'text-yellow-400', bg: 'bg-yellow-500/10' },
          { label: 'Approved',      value: safeCounts.approved || 0, icon: CheckCircle2, color: 'text-emerald-400', bg: 'bg-emerald-500/10' },
          { label: 'Hidden',        value: safeCounts.hidden || 0, icon: EyeOff, color: 'text-slate-400', bg: 'bg-slate-500/10' },
        ].map((stat) => (
          <div key={stat.label} className="p-5 rounded-[1.5rem] border border-white/5 bg-slate-900/50 flex items-center gap-4">
            <div className={`w-12 h-12 rounded-2xl ${stat.bg} flex items-center justify-center flex-shrink-0`}>
              <stat.icon className={`h-5 w-5 ${stat.color}`} />
            </div>
            <div>
              <p className="text-2xl font-black text-white">{stat.value}</p>
              <p className="text-xs text-slate-500 font-bold uppercase tracking-wider">{stat.label}</p>
            </div>
          </div>
        ))}
      </div>

      {/* Generate Link Panel */}
      <AnimatePresence>
        {showLinkPanel && (
          <motion.div
            initial={{ opacity: 0, height: 0 }} animate={{ opacity: 1, height: 'auto' }} exit={{ opacity: 0, height: 0 }}
            className="overflow-hidden"
          >
            <div className="p-6 rounded-[2rem] border border-[#FBB034]/20 bg-[#FBB034]/5">
              <div className="flex items-center gap-3 mb-4">
                <Link2 className="h-5 w-5 text-[#FBB034]" />
                <h3 className="text-lg font-black text-white">Generate Shareable Review Link</h3>
              </div>
              <p className="text-sm text-white/40 mb-4">Share this link with customers so they can submit reviews directly. No login required.</p>
              <div className="flex flex-col sm:flex-row gap-3">
                <input
                  type="text" value={linkLabel}
                  onChange={e => setLinkLabel(e.target.value)}
                  placeholder="Link label (e.g. 'Post-Purchase Review')"
                  className="flex-1 px-4 py-3 rounded-2xl bg-white/5 border border-white/10 text-white text-sm focus:outline-none focus:border-[#FBB034]/50 transition-all placeholder-white/20"
                />
                <button
                  onClick={generateLink} disabled={linkLoading}
                  className="flex items-center gap-2 px-6 py-3 rounded-2xl bg-[#FBB034] text-black font-black text-sm hover:bg-yellow-400 transition-all disabled:opacity-50"
                >
                  {linkLoading ? <RefreshCw className="h-4 w-4 animate-spin" /> : <Plus className="h-4 w-4" />}
                  Generate
                </button>
              </div>
              {generatedLink && (
                <motion.div
                  initial={{ opacity: 0, y: 10 }} animate={{ opacity: 1, y: 0 }}
                  className="mt-4 flex items-center gap-3 p-4 rounded-2xl bg-emerald-500/10 border border-emerald-500/20"
                >
                  <input
                    readOnly value={generatedLink}
                    className="flex-1 bg-transparent text-emerald-300 text-sm font-mono focus:outline-none truncate"
                  />
                  <button
                    onClick={copyLink}
                    className="flex items-center gap-1.5 px-4 py-2 rounded-xl bg-emerald-500/20 text-emerald-400 hover:bg-emerald-500/30 transition-all text-xs font-bold flex-shrink-0"
                  >
                    <Copy className="h-3.5 w-3.5" /> Copy
                  </button>
                </motion.div>
              )}
            </div>
          </motion.div>
        )}
      </AnimatePresence>

      {/* Filter Tabs */}
      <div className="flex gap-2 flex-wrap">
        {tabs.map(tab => (
          <button
            key={tab.key}
            onClick={() => setFilterStatus(tab.key)}
            className={`flex items-center gap-2 px-4 py-2 rounded-xl text-sm font-bold transition-all ${
              filterStatus === tab.key
                ? 'bg-[#FBB034] text-black shadow-[0_4px_20px_rgba(251,176,52,0.3)]'
                : 'bg-white/5 text-white/50 hover:bg-white/10 hover:text-white border border-white/10'
            }`}
          >
            {tab.label}
            <span className={`text-xs px-1.5 py-0.5 rounded-full ${filterStatus === tab.key ? 'bg-black/20' : 'bg-white/10'}`}>
              {tab.count}
            </span>
          </button>
        ))}
      </div>

      {/* Reviews Table */}
      {loading ? (
        <div className="space-y-3">
          {[...Array(5)].map((_, i) => (
            <div key={i} className="h-20 rounded-2xl bg-white/5 animate-pulse" />
          ))}
        </div>
      ) : reviews.length === 0 ? (
        <div className="text-center py-20">
          <MessageSquare className="h-12 w-12 text-white/10 mx-auto mb-4" />
          <p className="text-white/30 font-bold">No reviews found</p>
        </div>
      ) : (
        <div className="space-y-3">
          {reviews.map((review) => (
            <motion.div
              key={review.id}
              layout
              initial={{ opacity: 0, y: 10 }}
              animate={{ opacity: 1, y: 0 }}
              exit={{ opacity: 0, scale: 0.95 }}
              className="p-5 rounded-[1.5rem] border border-white/5 bg-slate-900/50 hover:border-white/10 transition-all group"
            >
              <div className="flex flex-col sm:flex-row sm:items-start gap-4">
                {/* Avatar + Product */}
                <div className="flex items-center gap-3 flex-shrink-0">
                  <div className="w-12 h-12 rounded-2xl overflow-hidden bg-white/5 flex-shrink-0">
                    <img
                      src={review.customer_picture || `https://ui-avatars.com/api/?name=${encodeURIComponent(review.customer_name)}&background=FBB034&color=000&size=96&bold=true`}
                      alt={review.customer_name}
                      className="w-full h-full object-cover"
                      onError={(e) => { (e.target as HTMLImageElement).src = `https://ui-avatars.com/api/?name=${encodeURIComponent(review.customer_name)}&background=FBB034&color=000&size=96&bold=true`; }}
                    />
                  </div>
                  {review.product_photo && (
                    <div className="w-12 h-12 rounded-2xl overflow-hidden bg-white/5 flex-shrink-0 ring-2 ring-[#FBB034]/20">
                      <img src={review.product_photo} alt="Product" className="w-full h-full object-cover" />
                    </div>
                  )}
                </div>

                {/* Content */}
                <div className="flex-1 min-w-0">
                  <div className="flex flex-wrap items-center gap-2 mb-1">
                    <span className="text-sm font-black text-white">{review.customer_name}</span>
                    <span className={`text-xs px-2 py-0.5 rounded-full border font-bold ${STATUS_COLORS[review.status]}`}>
                      {review.status}
                    </span>
                    <StarDisplay value={review.rating} />
                  </div>
                  <p className="text-sm text-white/50 line-clamp-2 mb-1">"{review.message}"</p>
                  <p className="text-xs text-white/20">{new Date(review.created_at).toLocaleString()}</p>
                </div>

                {/* Actions */}
                <div className="flex items-center gap-2 flex-shrink-0">
                  {actionLoading === review.id ? (
                    <RefreshCw className="h-4 w-4 text-white/30 animate-spin" />
                  ) : (
                    <>
                      {review.status !== 'approved' && (
                        <button
                          onClick={() => action(review.id, 'approve')}
                          title="Approve"
                          className="w-9 h-9 rounded-xl bg-emerald-500/10 text-emerald-400 hover:bg-emerald-500/20 transition-all flex items-center justify-center"
                        >
                          <CheckCircle2 className="h-4 w-4" />
                        </button>
                      )}
                      {review.status !== 'hidden' && (
                        <button
                          onClick={() => action(review.id, 'hide')}
                          title="Hide"
                          className="w-9 h-9 rounded-xl bg-slate-500/10 text-slate-400 hover:bg-slate-500/20 transition-all flex items-center justify-center"
                        >
                          <EyeOff className="h-4 w-4" />
                        </button>
                      )}
                      {review.status === 'hidden' && (
                        <button
                          onClick={() => action(review.id, 'pending')}
                          title="Set to Pending"
                          className="w-9 h-9 rounded-xl bg-yellow-500/10 text-yellow-400 hover:bg-yellow-500/20 transition-all flex items-center justify-center"
                        >
                          <Eye className="h-4 w-4" />
                        </button>
                      )}
                      <button
                        onClick={() => setReplyReview(review)}
                        title="Supplier Reply"
                        className="w-9 h-9 rounded-xl bg-[#FBB034]/10 text-[#FBB034] hover:bg-[#FBB034]/20 transition-all flex items-center justify-center"
                      >
                        <MessageSquare className="h-4 w-4" />
                      </button>
                      <button
                        onClick={() => setEditReview(review)}
                        title="Edit"
                        className="w-9 h-9 rounded-xl bg-blue-500/10 text-blue-400 hover:bg-blue-500/20 transition-all flex items-center justify-center"
                      >
                        <Edit3 className="h-4 w-4" />
                      </button>
                      <button
                        onClick={() => deleteReview(review.id)}
                        title="Delete"
                        className="w-9 h-9 rounded-xl bg-red-500/10 text-red-400 hover:bg-red-500/20 transition-all flex items-center justify-center"
                      >
                        <Trash2 className="h-4 w-4" />
                      </button>
                    </>
                  )}
                </div>
              </div>
            </motion.div>
          ))}
        </div>
      )}

      {/* Reply Modal */}
      <AnimatePresence>
        {replyReview && (
          <ReplyModal
            review={replyReview}
            onClose={() => setReplyReview(null)}
            onSaved={() => { load(); showToast('success', 'Supplier reply saved successfully'); }}
          />
        )}
      </AnimatePresence>

      {/* Edit Modal */}
      <AnimatePresence>
        {editReview && (
          <EditModal
            review={editReview}
            onClose={() => setEditReview(null)}
            onSaved={() => { load(); showToast('success', 'Review updated successfully'); }}
          />
        )}
      </AnimatePresence>

      {/* Add Modal */}
      <AnimatePresence>
        {showAddModal && (
          <AddModal
            onClose={() => setShowAddModal(false)}
            onAdded={() => { load(); showToast('success', 'Review added successfully'); }}
          />
        )}
      </AnimatePresence>
    </div>
  );
}
