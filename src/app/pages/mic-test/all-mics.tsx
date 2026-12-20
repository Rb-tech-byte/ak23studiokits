import { useEffect, useState, useCallback } from 'react';
import { Link } from 'react-router';
import { motion, AnimatePresence } from 'motion/react';
import { Search, SlidersHorizontal, X, ChevronDown, Mic2, BarChart3 } from 'lucide-react';
import { MicCard } from '../../components/mic-test/mic-card';
import api from '../../services/api';

export function AllMics() {
  const [mics, setMics] = useState<any[]>([]);
  const [brands, setBrands] = useState<any[]>([]);
  const [types, setTypes] = useState<any[]>([]);
  const [loading, setLoading] = useState(true);
  const [search, setSearch] = useState('');
  const [selectedBrands, setSelectedBrands] = useState<string[]>([]);
  const [selectedTypes, setSelectedTypes] = useState<string[]>([]);
  const [maxPrice, setMaxPrice] = useState(5000);
  const [sortBy, setSortBy] = useState('newest');
  const [page, setPage] = useState(1);
  const [pagination, setPagination] = useState({ total: 0, total_pages: 1 });

  const perPage = 6;

  const fetchMics = useCallback(async () => {
    setLoading(true);
    try {
      const res = await api.micTest.getAll({
        search: search || undefined,
        brand: selectedBrands.length > 0 ? selectedBrands.join(',') : undefined,
        mic_type: selectedTypes.length > 0 ? selectedTypes.join(',') : undefined,
        max_price: maxPrice < 5000 ? String(maxPrice) : undefined,
        page,
        per_page: perPage,
        sort_by: sortBy === 'price_low' || sortBy === 'price_high' ? 'price' : (sortBy === 'name_asc' ? 'name' : 'created_at'),
        sort_order: sortBy === 'price_low' || sortBy === 'name_asc' ? 'asc' : 'desc'
      });
      if (res && res.success) {
        setMics(Array.isArray(res.data) ? res.data : []);
        const pageInfo = res.pagination || (res as any).metadata || { total: Array.isArray(res.data) ? res.data.length : 0, total_pages: 1 };
        setPagination({
          total: Number(pageInfo.total ?? (Array.isArray(res.data) ? res.data.length : 0)),
          total_pages: Number(pageInfo.total_pages ?? Math.max(1, Math.ceil((pageInfo.total ?? 0) / perPage)))
        });
      }
    } catch (e) {
      console.error('Failed to fetch mics:', e);
    }
    setLoading(false);
  }, [search, selectedBrands, selectedTypes, maxPrice, page, sortBy]);

  useEffect(() => {
    const timer = setTimeout(() => {
      fetchMics();
    }, 300); // Small debounce for search
    return () => clearTimeout(timer);
  }, [fetchMics]);

  useEffect(() => {
    api.micTest.getBrands().then(r => { if (r.success && Array.isArray(r.data)) setBrands(r.data); });
    api.micTest.getTypes().then(r => { if (r.success && Array.isArray(r.data)) setTypes(r.data); });
  }, []);

  const handlePageChange = (newPage: number) => {
    setPage(newPage);
    window.scrollTo({ top: 120, behavior: 'smooth' });
  };

  const toggleBrand = (brand: string) => {
    setSelectedBrands(prev => 
      prev.includes(brand) ? prev.filter(b => b !== brand) : [...prev, brand]
    );
    setPage(1);
  };

  const toggleType = (type: string) => {
    setSelectedTypes(prev => 
      prev.includes(type) ? prev.filter(t => t !== type) : [...prev, type]
    );
    setPage(1);
  };

  const clearFilters = () => {
    setSearch('');
    setSelectedBrands([]);
    setSelectedTypes([]);
    setMaxPrice(5000);
    setSortBy('newest');
    setPage(1);
  };

  const totalRecords = pagination?.total || mics.length;
  const startRecord = totalRecords > 0 ? (page - 1) * perPage + 1 : 0;
  const endRecord = Math.min(startRecord + mics.length - 1, totalRecords);

  return (
    <div className="min-h-screen bg-[#0A0A0F] py-12 text-white">
      <div className="container mx-auto px-4 max-w-7xl">
        {/* Header Section */}
        <div className="mb-10 flex flex-col sm:flex-row sm:items-end justify-between gap-4">
          <div>
            <h1 className="text-4xl font-black text-white uppercase tracking-tight mb-2">MIC TEST</h1>
            <nav className="flex items-center gap-2 text-xs font-bold text-gray-500 uppercase tracking-widest">
              <Link to="/" className="hover:text-[#F59E0B]">Home</Link>
              <span className="text-gray-700">/</span>
              <span className="text-gray-300">Mic Test</span>
            </nav>
          </div>
          <Link
            to="/mic-test/compare"
            className="inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-lg border border-white/10 hover:border-[#F59E0B] text-white hover:text-[#F59E0B] text-xs font-black uppercase tracking-widest transition-colors"
          >
            <BarChart3 className="h-4 w-4" />
            Compare Mics
          </Link>
        </div>

        <div className="flex flex-col lg:flex-row gap-10">
          {/* Sidebar */}
          <aside className="lg:w-72 flex-shrink-0">
            <div className="sticky top-24 space-y-10">
              {/* Filter Header */}
              <div className="flex items-center justify-between">
                <h3 className="text-xs font-black text-white uppercase tracking-[0.2em]">FILTERS</h3>
                {(selectedBrands.length > 0 || selectedTypes.length > 0 || search || maxPrice < 5000) && (
                  <button onClick={clearFilters} className="text-[10px] font-bold text-gray-500 hover:text-[#F59E0B] uppercase tracking-widest transition-colors">
                    Clear All
                  </button>
                )}
              </div>

              {/* Search */}
              <div className="relative group">
                <Search className="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-gray-600 group-focus-within:text-[#F59E0B] transition-colors" />
                <input
                  type="text"
                  placeholder="Search microphones..."
                  value={search}
                  onChange={(e) => { setSearch(e.target.value); setPage(1); }}
                  className="w-full bg-[#15151A] border border-white/5 rounded-lg pl-10 pr-4 py-3 text-sm text-white placeholder-gray-600 focus:outline-none focus:border-[#F59E0B] transition-colors"
                />
              </div>

              {/* Brand Filter */}
              <div className="space-y-4">
                <div className="flex items-center justify-between">
                  <h4 className="text-[11px] font-bold text-gray-400 uppercase tracking-widest">BRAND</h4>
                  <ChevronDown className="h-3 w-3 text-gray-600" />
                </div>
                <div className="space-y-3 max-h-64 overflow-y-auto pr-1">
                  {brands.map((b, idx) => {
                    const brandName = typeof b === 'string' ? b : (b?.name || `brand-${idx}`);
                    const brandCount = typeof b === 'object' && b?.mic_count !== undefined ? b.mic_count : null;
                    return (
                      <label key={brandName} className="flex items-center justify-between group cursor-pointer select-none">
                        <div className="flex items-center gap-3">
                          <div className={`w-4 h-4 rounded border flex items-center justify-center transition-all ${
                            selectedBrands.includes(brandName) ? 'bg-[#F59E0B] border-[#F59E0B]' : 'border-white/10 group-hover:border-white/20'
                          }`}>
                            {selectedBrands.includes(brandName) && <div className="w-1.5 h-1.5 rounded-full bg-white" />}
                          </div>
                          <input 
                            type="checkbox" 
                            checked={selectedBrands.includes(brandName)} 
                            onChange={() => toggleBrand(brandName)}
                            className="hidden"
                          />
                          <span className={`text-xs font-medium transition-colors ${
                            selectedBrands.includes(brandName) ? 'text-white font-bold' : 'text-gray-400 group-hover:text-gray-200'
                          }`}>{brandName}</span>
                        </div>
                        {brandCount !== null && <span className="text-[10px] font-bold text-gray-600 bg-white/5 px-1.5 py-0.5 rounded">{brandCount}</span>}
                      </label>
                    );
                  })}
                </div>
              </div>

              {/* Type Filter */}
              <div className="space-y-4">
                <div className="flex items-center justify-between">
                  <h4 className="text-[11px] font-bold text-gray-400 uppercase tracking-widest">TYPE</h4>
                  <ChevronDown className="h-3 w-3 text-gray-600" />
                </div>
                <div className="space-y-3">
                  {types.map((t, idx) => {
                    const typeName = typeof t === 'string' ? t : (t?.name || `type-${idx}`);
                    const typeCount = typeof t === 'object' && t?.mic_count !== undefined ? t.mic_count : null;
                    return (
                      <label key={typeName} className="flex items-center justify-between group cursor-pointer select-none">
                        <div className="flex items-center gap-3">
                          <div className={`w-4 h-4 rounded border flex items-center justify-center transition-all ${
                            selectedTypes.includes(typeName) ? 'bg-[#F59E0B] border-[#F59E0B]' : 'border-white/10 group-hover:border-white/20'
                          }`}>
                            {selectedTypes.includes(typeName) && <div className="w-1.5 h-1.5 rounded-full bg-white" />}
                          </div>
                          <input 
                            type="checkbox" 
                            checked={selectedTypes.includes(typeName)} 
                            onChange={() => toggleType(typeName)}
                            className="hidden"
                          />
                          <span className={`text-xs font-medium transition-colors ${
                            selectedTypes.includes(typeName) ? 'text-white font-bold' : 'text-gray-400 group-hover:text-gray-200'
                          }`}>{typeName}</span>
                        </div>
                        {typeCount !== null && <span className="text-[10px] font-bold text-gray-600 bg-white/5 px-1.5 py-0.5 rounded">{typeCount}</span>}
                      </label>
                    );
                  })}
                </div>
              </div>

            </div>
          </aside>

          {/* Main Content */}
          <div className="flex-1">
            {/* Grid Header */}
            <div className="flex flex-col sm:flex-row items-center justify-between mb-8 pb-8 border-b border-white/5 gap-4">
              <span className="text-[10px] font-bold text-gray-400 uppercase tracking-widest">
                Showing {startRecord}-{endRecord} of {totalRecords} mics
              </span>
              <div className="flex items-center gap-4">
                <div className="relative">
                  <select 
                    value={sortBy}
                    onChange={(e) => { setSortBy(e.target.value); setPage(1); }}
                    className="bg-[#15151A] border border-white/5 rounded-lg pl-4 pr-10 py-2.5 text-xs font-bold text-white appearance-none focus:outline-none focus:border-[#F59E0B] transition-colors uppercase tracking-widest cursor-pointer"
                  >
                    <option value="newest">Newest First</option>
                    <option value="price_low">Price: Low to High</option>
                    <option value="price_high">Price: High to Low</option>
                    <option value="name_asc">Name: A to Z</option>
                  </select>
                  <ChevronDown className="absolute right-3 top-1/2 -translate-y-1/2 h-3 w-3 text-gray-500 pointer-events-none" />
                </div>
              </div>
            </div>

            {/* Grid */}
            <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-8">
              {loading ? (
                [...Array(6)].map((_, i) => (
                  <div key={i} className="aspect-square rounded-2xl bg-[#15151A] animate-pulse" />
                ))
              ) : mics.length > 0 ? (
                <AnimatePresence mode="popLayout">
                  {mics.map(mic => (
                    <motion.div
                      key={mic.id}
                      layout
                      initial={{ opacity: 0, scale: 0.95 }}
                      animate={{ opacity: 1, scale: 1 }}
                      exit={{ opacity: 0, scale: 0.95 }}
                      transition={{ duration: 0.2 }}
                    >
                      <MicCard mic={mic} />
                    </motion.div>
                  ))}
                </AnimatePresence>
              ) : (
                <div className="col-span-full py-20 text-center bg-[#15151A]/30 border border-white/5 rounded-2xl">
                   <Mic2 className="h-16 w-16 text-gray-700 mx-auto mb-4" />
                   <p className="text-gray-400 font-bold uppercase tracking-widest mb-4">No microphones found matching your criteria</p>
                   <button onClick={clearFilters} className="px-5 py-2 bg-[#F59E0B] text-black font-bold rounded-lg text-xs uppercase tracking-wider hover:bg-amber-400 transition-colors">
                     Reset Filters
                   </button>
                </div>
              )}
            </div>

            {/* Pagination */}
            {(pagination?.total_pages ?? 1) > 1 && (
              <div className="mt-16 flex items-center justify-center gap-2">
                <button 
                  disabled={page <= 1}
                  onClick={() => handlePageChange(Math.max(1, page - 1))}
                  className={`w-10 h-10 flex items-center justify-center rounded-lg border border-white/5 transition-all ${
                    page <= 1 ? 'opacity-30 cursor-not-allowed text-gray-600' : 'text-gray-400 hover:text-white hover:border-white/20'
                  }`}
                  aria-label="Previous Page"
                >
                  <ChevronDown className="h-4 w-4 rotate-90" />
                </button>
                {[...Array(pagination?.total_pages || 1)].map((_, i) => {
                  const pageNum = i + 1;
                  return (
                    <button
                      key={pageNum}
                      onClick={() => handlePageChange(pageNum)}
                      className={`w-10 h-10 flex items-center justify-center rounded-lg text-xs font-black transition-all ${
                        page === pageNum ? 'bg-[#F59E0B] text-black shadow-lg shadow-amber-900/40' : 'bg-[#15151A] border border-white/5 text-gray-400 hover:text-white hover:border-white/20'
                      }`}
                    >
                      {pageNum}
                    </button>
                  );
                })}
                <button 
                  disabled={page >= (pagination?.total_pages || 1)}
                  onClick={() => handlePageChange(Math.min(pagination?.total_pages || 1, page + 1))}
                  className={`w-10 h-10 flex items-center justify-center rounded-lg border border-white/5 transition-all ${
                    page >= (pagination?.total_pages || 1) ? 'opacity-30 cursor-not-allowed text-gray-600' : 'text-gray-400 hover:text-white hover:border-white/20'
                  }`}
                  aria-label="Next Page"
                >
                  <ChevronDown className="h-4 w-4 -rotate-90" />
                </button>
              </div>
            )}
          </div>
        </div>
      </div>
    </div>
  );
}
