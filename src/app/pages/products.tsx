import { useState, useMemo, useEffect } from 'react';
import { Link, useSearchParams } from 'react-router';
import { Filter, Star, Search, ChevronDown, ChevronUp, X, Loader2 } from 'lucide-react';
import { motion } from 'motion/react';
import api, { Product, Category } from '../services/api';
import { useCart } from '../context/cart-context';
import { useLanguage } from '../context/language-context';
import { useCurrency } from '../context/currency-context';
import {
  Sheet,
  SheetContent,
  SheetHeader,
  SheetTitle,
  SheetTrigger,
} from '../components/ui/sheet';
import { ProductCard } from '../components/product-card';

export function Products() {
  const [searchParams, setSearchParams] = useSearchParams();
  const { addToCart } = useCart();
  const { t } = useLanguage();
  const { formatPrice } = useCurrency();
  const [isFilterOpen, setIsFilterOpen] = useState(false);

  // Data State
  const [products, setProducts] = useState<Product[]>([]);
  const [categories, setCategories] = useState<Category[]>([]);
  const [loading, setLoading] = useState(true);
  const [totalItems, setTotalItems] = useState(0);

  // Filter State
  const [searchQuery, setSearchQuery] = useState('');
  const [selectedCategory, setSelectedCategory] = useState<string>(
    searchParams.get('category') || 'all'
  );
  const [selectedSubcategory, setSelectedSubcategory] = useState<string>(
    searchParams.get('subcategory') || 'all'
  );
  const [expandedCategory, setExpandedCategory] = useState<string | null>(
    searchParams.get('category') || null
  );

  // Price Range: 'all' | 'under50' | '50to100' | 'over100'
  const [priceRange, setPriceRange] = useState<string>('all');

  // Sort By: 'popular' | 'price-low' | 'price-high' | 'rating'
  const [sortBy, setSortBy] = useState<string>('popular');

  const [currentPage, setCurrentPage] = useState(1);
  const productsPerPage = 9; // Increased for better grid view

  // Fetch Categories on Mount
  useEffect(() => {
    const fetchCategories = async () => {
      try {
        const response = await api.categories.getAll();
        if (response.success) {
          setCategories(response.data);
        }
      } catch (error) {
        console.error('Failed to fetch categories:', error);
      }
    };
    fetchCategories();
  }, []);

  // Fetch Products when filters change
  useEffect(() => {
    const fetchProducts = async () => {
      setLoading(true);
      try {
        // Map frontend sort to backend sort
        let apiSort: 'popular' | 'price_low' | 'price_high' | 'rating' | 'newest' = 'popular';
        if (sortBy === 'price-low') apiSort = 'price_low';
        else if (sortBy === 'price-high') apiSort = 'price_high';
        else if (sortBy === 'rating') apiSort = 'rating';
        else if (sortBy === 'newest') apiSort = 'newest';

        // Map Price Range to Min/Max
        let minPrice: number | undefined;
        let maxPrice: number | undefined;
        if (priceRange === 'under50') { maxPrice = 50; }
        else if (priceRange === '50to100') { minPrice = 50; maxPrice = 100; }
        else if (priceRange === 'over100') { minPrice = 100; }

        const response = await api.products.getAll({
          category: selectedCategory !== 'all' ? selectedCategory : undefined,
          subcategory: selectedSubcategory !== 'all' ? selectedSubcategory : undefined,
          search: searchQuery || undefined,
          min_price: minPrice,
          max_price: maxPrice,
          sort: apiSort,
          limit: productsPerPage,
          offset: (currentPage - 1) * productsPerPage,
          page: currentPage
        });

        if (response.success) {
          setProducts(response.data);
          setTotalItems(response.total);
        }
      } catch (error) {
        console.error('Failed to fetch products:', error);
        setProducts([]);
      } finally {
        setLoading(false);
      }
    };

    // Only debounce when actively typing a search query; otherwise fetch immediately
    const delay = searchQuery ? 150 : 0;
    const timeoutId = setTimeout(() => {
      fetchProducts();
    }, delay);

    return () => clearTimeout(timeoutId);
  }, [selectedCategory, selectedSubcategory, searchQuery, priceRange, sortBy, currentPage]);

  const totalPages = Math.ceil(totalItems / productsPerPage);

  const handleCategoryChange = (catValue: string) => {
    setSelectedCategory(catValue);
    setSelectedSubcategory('all');
    setExpandedCategory(catValue === 'all' ? null : catValue);
    setCurrentPage(1);

    if (catValue === 'all') {
      searchParams.delete('category');
      searchParams.delete('subcategory');
    } else {
      searchParams.set('category', catValue);
      searchParams.delete('subcategory');
    }
    setSearchParams(searchParams);
  };

  const handleSubcategoryChange = (subValue: string) => {
    setSelectedSubcategory(subValue);
    setCurrentPage(1);

    if (subValue === 'all') {
      searchParams.delete('subcategory');
    } else {
      searchParams.set('subcategory', subValue);
    }
    setSearchParams(searchParams);
  };

  const handlePageChange = (page: number) => {
    setCurrentPage(page);
    window.scrollTo({ top: 0, behavior: 'smooth' });
  };

  // Render Filter Content
  const renderFilterContent = () => (
    <div className="space-y-6">
      {/* Search */}
      <div>
        <label className="block mb-2 font-bold">{t('common.search')}</label>
        <div className="relative">
          <Search className="absolute left-3 top-1/2 -translate-y-1/2 h-5 w-5 text-muted-foreground" />
          <input
            type="text"
            placeholder={`${t('common.search')}...`}
            value={searchQuery}
            onChange={(e) => setSearchQuery(e.target.value)}
            className="w-full pl-10 pr-4 py-2 bg-secondary border border-[#FBB034]/20 rounded-lg focus:outline-none focus:border-[#FBB034] transition-colors"
          />
        </div>
      </div>

      {/* Category Filter with Subcategories */}
      <div>
        <div className="flex items-center gap-2 mb-3">
          <Filter className="h-5 w-5 text-[#FBB034]" />
          <label className="font-bold">{t('products.category')}</label>
        </div>
        <div className="space-y-1">
          {/* 'All' Option */}
          <button
            onClick={() => handleCategoryChange('all')}
            className={`w-full text-left px-4 py-2 rounded-lg transition-all ${selectedCategory === 'all'
              ? 'bg-[#FBB034] text-black font-bold shadow-xs'
              : 'bg-secondary hover:bg-secondary/80 text-foreground'
              }`}
          >
            {t('products.all')}
          </button>

          {categories.map((cat) => {
            const hasSubcategories = cat.subcategories && cat.subcategories.length > 0;
            const isExpanded = expandedCategory === cat.slug;
            const isSelected = selectedCategory === cat.slug;

            return (
              <div key={cat.id}>
                <div className="flex items-center gap-1">
                  <button
                    onClick={() => handleCategoryChange(cat.slug)}
                    className={`flex-1 text-left px-4 py-2 rounded-lg transition-all ${isSelected
                      ? 'bg-[#FBB034] text-black font-bold shadow-xs'
                      : 'bg-secondary hover:bg-secondary/80 text-foreground'
                      }`}
                  >
                    {cat.name}
                  </button>
                  {hasSubcategories && (
                    <button
                      onClick={() => {
                        if (isExpanded) {
                          setExpandedCategory(null);
                        } else {
                          setExpandedCategory(cat.slug);
                          if (!isSelected) handleCategoryChange(cat.slug);
                        }
                      }}
                      className={`px-2 py-2 rounded-lg transition-all ${isSelected
                        ? 'bg-[#FBB034]/20 text-[#FBB034] hover:bg-[#FBB034]/30'
                        : 'bg-secondary hover:bg-secondary/80 text-foreground'
                        }`}
                    >
                      {isExpanded ? (
                        <ChevronUp className="h-4 w-4" />
                      ) : (
                        <ChevronDown className="h-4 w-4" />
                      )}
                    </button>
                  )}
                </div>

                {/* Subcategories */}
                {isExpanded && isSelected && hasSubcategories && (
                  <motion.div
                    initial={{ opacity: 0, height: 0 }}
                    animate={{ opacity: 1, height: 'auto' }}
                    exit={{ opacity: 0, height: 0 }}
                    className="ml-4 mt-1 space-y-1 border-l-2 border-[#FBB034]/30 pl-2"
                  >
                    <button
                      onClick={() => handleSubcategoryChange('all')}
                      className={`w-full text-left px-3 py-1.5 rounded-lg text-sm transition-all ${selectedSubcategory === 'all'
                        ? 'bg-[#FBB034] text-black font-bold shadow-xs'
                        : 'bg-secondary/50 hover:bg-secondary text-foreground'
                        }`}
                    >
                      {t('products.allSubcategories')}
                    </button>
                    {cat.subcategories!.map((subcat) => (
                      <button
                        key={subcat.id}
                        onClick={() => handleSubcategoryChange(subcat.slug)}
                        className={`w-full text-left px-3 py-1.5 rounded-lg text-sm transition-all ${selectedSubcategory === subcat.slug
                          ? 'bg-[#FBB034] text-black font-bold shadow-xs'
                          : 'bg-secondary/50 hover:bg-secondary text-foreground'
                          }`}
                      >
                        {subcat.name}
                      </button>
                    ))}
                  </motion.div>
                )}
              </div>
            );
          })}
        </div>
      </div>

      {/* Price Range */}
      <div>
        <label className="block font-bold mb-3">{t('products.priceRange')}</label>
        <div className="space-y-2">
          {[
            { value: 'all', label: t('products.all') },
            { value: 'under50', label: 'Under $50' },
            { value: '50to100', label: '$50 - $100' },
            { value: 'over100', label: 'Over $100' },
          ].map((range) => (
            <button
              key={range.value}
              onClick={() => setPriceRange(range.value as any)}
              className={`w-full text-left px-4 py-2 rounded-lg transition-all ${priceRange === range.value
                ? 'bg-[#FBB034] text-black font-bold shadow-xs'
                : 'bg-secondary hover:bg-secondary/80 text-foreground'
                }`}
            >
              {range.label}
            </button>
          ))}
        </div>
      </div>

      {/* Sort By */}
      <div>
        <label className="block font-bold mb-3">{t('products.sortBy')}</label>
        <select
          value={sortBy}
          onChange={(e) => setSortBy(e.target.value as any)}
          className="w-full px-4 py-2 bg-secondary border border-[#FBB034]/20 rounded-lg focus:outline-none focus:border-[#FBB034] transition-colors"
        >
          <option value="popular">{t('products.popular')}</option>
          <option value="price-low">{t('products.priceLowToHigh')}</option>
          <option value="price-high">{t('products.priceHighToLow')}</option>
          <option value="rating">{t('productDetail.rating')}</option>
        </select>
      </div>
    </div>
  );

  return (
    <div className="min-h-screen">
      <div className="container mx-auto px-4 py-8">
        <div className="grid lg:grid-cols-4 gap-8">
          {/* Desktop Filters Sidebar */}
          <aside className="hidden lg:block lg:col-span-1">
            <div className="sticky top-24">
              {renderFilterContent()}
            </div>
          </aside>

          {/* Products Grid */}
          <div className="lg:col-span-3">
            {/* Mobile Filter Button */}
            <div className="lg:hidden mb-6">
              <Sheet open={isFilterOpen} onOpenChange={setIsFilterOpen}>
                <SheetTrigger asChild>
                  <button className="w-full flex items-center justify-center gap-2 px-4 py-3 bg-[#FBB034] text-white rounded-lg hover:bg-[#FBB034] transition-all">
                    <Filter className="h-5 w-5" />
                    {t('products.filters')} & {t('common.search')}
                  </button>
                </SheetTrigger>
                <SheetContent side="left" className="w-[85vw] sm:w-[400px] overflow-y-auto">
                  <SheetHeader>
                    <SheetTitle className="text-2xl font-bold">
                      {t('products.filters')}
                    </SheetTitle>
                  </SheetHeader>
                  <div className="mt-6">
                    {renderFilterContent()}
                  </div>
                </SheetContent>
              </Sheet>
            </div>

            <div className="mb-6 flex items-center justify-between">
              <p className="text-muted-foreground">
                {totalItems} {t('products.resultsFound')}
              </p>
            </div>

            {loading ? (
              <div className="flex justify-center items-center py-20">
                <Loader2 className="h-10 w-10 animate-spin text-[#FBB034]" />
              </div>
            ) : products.length === 0 ? (
              <div className="text-center py-20">
                <p className="text-xl text-muted-foreground mb-4">{t('products.noResults')}</p>
                <button
                  onClick={() => {
                    setSearchQuery('');
                    setSelectedCategory('all');
                    setSelectedSubcategory('all');
                    setPriceRange('all');
                    setExpandedCategory(null);
                    searchParams.delete('category');
                    searchParams.delete('subcategory');
                    setSearchParams(searchParams);
                  }}
                  className="text-[#FBB034] hover:underline"
                >
                  {t('products.tryAdjusting')}
                </button>
              </div>
            ) : (
              <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
                {products.map((product, index) => (
                  <ProductCard key={product.id} product={product} index={index} />
                ))}
              </div>
            )}

            {/* Pagination */}
            {totalPages > 1 && (
              <div className="mt-8 flex items-center justify-center">
                <button
                  onClick={() => handlePageChange(currentPage - 1)}
                  disabled={currentPage === 1}
                  className="px-4 py-2 bg-secondary border border-[#FBB034]/20 rounded-lg focus:outline-none focus:border-[#FBB034] transition-colors disabled:opacity-50"
                >
                  {t('common.previous')}
                </button>
                <span className="mx-4 text-muted-foreground">
                  {currentPage} {t('common.of')} {totalPages}
                </span>
                <button
                  onClick={() => handlePageChange(currentPage + 1)}
                  disabled={currentPage === totalPages}
                  className="px-4 py-2 bg-secondary border border-[#FBB034]/20 rounded-lg focus:outline-none focus:border-[#FBB034] transition-colors disabled:opacity-50"
                >
                  {t('common.next')}
                </button>
              </div>
            )}
          </div>
        </div>
      </div>
    </div>
  );
}
