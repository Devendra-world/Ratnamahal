import React from 'react';
import { Heart, Eye } from 'lucide-react';
import { formatINR, JewelleryProduct } from '../data/jewelleryData';

interface Props {
  product: JewelleryProduct;
  inWishlist: boolean;
  onToggleWishlist: (id: number) => void;
  onAddToBag: (product: JewelleryProduct) => void;
  onOpenDetail: (product: JewelleryProduct) => void;
}

export const ProductCard: React.FC<Props> = ({
  product,
  inWishlist,
  onToggleWishlist,
  onAddToBag,
  onOpenDetail,
}) => {
  const isOrig = product.department === 'original_gold';
  const metaText = isOrig
    ? ['Original Gold', 'Made to Order', product.goldPurity || product.designStyle].filter(Boolean).join(' · ')
    : `${product.platingType || '24K Finish'} · Imitation Gold`;

  return (
    <article className="group flex flex-col overflow-hidden rounded-lg border border-[#231410]/10 bg-white transition-all duration-200 hover:-translate-y-0.5 hover:shadow-lg">
      <div className="relative aspect-[4/3] overflow-hidden bg-[#F3ECE1]">
        <button
          type="button"
          onClick={() => onOpenDetail(product)}
          className="block h-full w-full text-left"
          aria-label={`View ${product.name}`}
        >
          <img
            src={product.images[0]}
            alt={product.name}
            loading="lazy"
            referrerPolicy="no-referrer"
            className="h-full w-full object-cover transition-transform duration-500 group-hover:scale-105"
          />
        </button>
        <button
          type="button"
          onClick={() => onToggleWishlist(product.id)}
          aria-label={inWishlist ? 'Remove from wishlist' : 'Save to wishlist'}
          className="absolute top-3 right-3 flex h-9 w-9 items-center justify-center rounded-full bg-white/90 text-[#4A0E1B] shadow-sm transition-colors hover:bg-white"
        >
          <Heart className={`h-4 w-4 ${inWishlist ? 'fill-[#4A0E1B]' : ''}`} />
        </button>
      </div>

      <div className="flex flex-1 flex-col p-4">
        <div className="text-xs text-[#665852]">
          {metaText}
          {product.isNewArrival ? ' · New Arrival' : product.isBestseller ? ' · Bestseller' : ''}
        </div>
        <h3 className="font-display mt-1.5 text-xl leading-snug font-semibold text-[#231410]">
          <button type="button" onClick={() => onOpenDetail(product)} className="text-left hover:text-[#4A0E1B]">
            {product.name}
          </button>
        </h3>
        <div className="font-mono-tabular mt-1 text-xs text-[#665852]">SKU: {product.sku}</div>

        {isOrig ? (
          <>
            <div className="mt-auto flex flex-wrap items-center justify-between gap-2 pt-3">
              <span className="font-display text-base font-bold text-[#4A0E1B]">Price on Request</span>
              <span className="rounded border border-[#C89B3C]/50 bg-[#FBF5E6] px-2 py-0.5 text-[10px] font-semibold tracking-wider uppercase text-[#8B651A]">
                Made to Order
              </span>
            </div>
            <div className="mt-3 grid grid-cols-[1fr_auto] gap-2">
              <button
                type="button"
                onClick={() => onOpenDetail(product)}
                className="rounded bg-[#4A0E1B] px-3 py-2 text-xs font-semibold text-[#FFFDF9] transition-colors hover:bg-[#320811] whitespace-nowrap"
              >
                Request a Quote
              </button>
              <button
                type="button"
                onClick={() => onOpenDetail(product)}
                className="inline-flex items-center gap-1 rounded border border-[#C89B3C]/50 px-3 py-2 text-xs font-semibold text-[#4A0E1B] transition-colors hover:bg-[#F7EFE0] whitespace-nowrap"
              >
                <Eye className="h-3.5 w-3.5" />
                Inspect
              </button>
            </div>
          </>
        ) : (
          <>
            <div className="mt-auto flex items-baseline justify-between gap-2 pt-3">
              <span className="font-mono-tabular text-base font-bold text-[#4A0E1B]">{formatINR(product.price)}</span>
              {product.compareAtPrice && product.compareAtPrice > product.price && (
                <span className="font-mono-tabular text-xs text-[#665852] line-through">
                  {formatINR(product.compareAtPrice)}
                </span>
              )}
            </div>
            <div className="mt-3 grid grid-cols-[1fr_auto] gap-2">
              <button
                type="button"
                disabled={product.stockQty <= 0}
                onClick={() => onAddToBag(product)}
                className="rounded bg-[#4A0E1B] px-3 py-2 text-xs font-semibold text-[#FFFDF9] transition-colors hover:bg-[#320811] disabled:opacity-50 whitespace-nowrap"
              >
                {product.stockQty > 0 ? 'Add to Bag' : 'Out of Stock'}
              </button>
              <button
                type="button"
                onClick={() => onOpenDetail(product)}
                className="inline-flex items-center gap-1 rounded border border-[#C89B3C]/50 px-3 py-2 text-xs font-semibold text-[#4A0E1B] transition-colors hover:bg-[#F7EFE0] whitespace-nowrap"
              >
                <Eye className="h-3.5 w-3.5" />
                Inspect
              </button>
            </div>
          </>
        )}
      </div>
    </article>
  );
};
