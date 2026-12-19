import { useState } from 'react';
import { Share2, Copy, CheckCircle, ExternalLink } from 'lucide-react';
import { motion } from 'motion/react';
import { useCurrency } from '../context/currency-context';

interface ProductPreviewProps {
  product: {
    id: string | number;
    name: string;
    description: string;
    image: string;
    price?: number;
    price_tzs?: number;
    category?: string;
  };
  shareUrl?: string;
}

export function ProductPreview({ product, shareUrl }: ProductPreviewProps) {
  const { formatPrice } = useCurrency();
  const [copied, setCopied] = useState(false);
  const finalShareUrl = shareUrl || `${window.location.origin}/products/${product.id}`;

  const handleCopyLink = () => {
    navigator.clipboard.writeText(finalShareUrl);
    setCopied(true);
    setTimeout(() => setCopied(false), 2000);
  };

  return (
    <div className="bg-card border border-border rounded-xl p-6 shadow-sm">
      <div className="flex items-center gap-3 mb-6">
        <Share2 className="h-5 w-5 text-primary" />
        <h3 className="text-xl font-bold">Campaign Preview</h3>
      </div>
      
      <p className="text-sm text-muted-foreground mb-4">
        This is how your product will appear when shared on social media or via direct link.
      </p>

      {/* Social Media Preview Card */}
      <div className="border border-border rounded-xl overflow-hidden max-w-md mx-auto bg-background shadow-md">
        <div className="aspect-video w-full bg-secondary overflow-hidden">
          {product.image ? (
            <img 
              src={product.image} 
              alt={product.name} 
              className="w-full h-full object-cover"
            />
          ) : (
            <div className="w-full h-full flex items-center justify-center text-muted-foreground bg-muted">
              No Image
            </div>
          )}
        </div>
        <div className="p-4 bg-secondary/10">
          <p className="text-xs uppercase tracking-wider text-muted-foreground mb-1">
            {product.category || 'Product'}
          </p>
          <h4 className="font-bold text-lg mb-2 line-clamp-1">{product.name}</h4>
          <p className="text-sm text-muted-foreground line-clamp-2">
            {product.description || 'Check out this amazing product on our store.'}
          </p>
          {product.price !== undefined && (
            <div className="mt-3 font-medium text-primary">
              {formatPrice(product.price, product.price_tzs)}
            </div>
          )}
        </div>
      </div>

      <div className="mt-6 flex flex-col sm:flex-row gap-3 items-center">
        <div className="flex-1 w-full bg-secondary bg-opacity-50 border border-border rounded-lg px-4 py-3 flex items-center overflow-hidden">
          <span className="truncate text-sm text-muted-foreground mr-2">
            {finalShareUrl}
          </span>
        </div>
        <button
          onClick={handleCopyLink}
          className={`flex items-center justify-center gap-2 px-6 py-3 rounded-lg font-medium transition-all w-full sm:w-auto ${
            copied ? 'bg-green-500/20 text-green-500' : 'bg-primary text-primary-foreground hover:bg-primary/90'
          }`}
        >
          {copied ? (
            <>
              <CheckCircle className="h-4 w-4" />
              Copied!
            </>
          ) : (
            <>
              <Copy className="h-4 w-4" />
              Copy Link
            </>
          )}
        </button>
        <a
          href={finalShareUrl}
          target="_blank"
          rel="noopener noreferrer"
          className="flex items-center justify-center gap-2 px-4 py-3 border border-border rounded-lg hover:bg-secondary transition-colors w-full sm:w-auto cursor-pointer"
        >
          <ExternalLink className="h-4 w-4" />
        </a>
      </div>
    </div>
  );
}
