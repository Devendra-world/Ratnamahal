import React, { useState } from 'react';
import { X, Heart, ShieldCheck, CheckCircle2 } from 'lucide-react';
import { DesignEnquiry, formatINR, JewelleryProduct, ReviewItem } from '../data/jewelleryData';

interface Props {
  product: JewelleryProduct;
  reviews: ReviewItem[];
  relatedProducts: JewelleryProduct[];
  inWishlist: boolean;
  defaultCustomerName?: string;
  defaultCustomerPhone?: string;
  defaultCustomerEmail?: string;
  onClose: () => void;
  onAddToBag: (product: JewelleryProduct, qty: number, buyNow?: boolean) => void;
  onToggleWishlist: (id: number) => void;
  onSubmitReview: (productId: number, reviewerName: string, rating: number, title: string, comment: string) => void;
  onSubmitEnquiry: (payload: Omit<DesignEnquiry, 'id' | 'enquiryNumber' | 'status' | 'createdAt'>) => DesignEnquiry;
  onSelectProduct: (p: JewelleryProduct) => void;
}

export const ProductDetailModal: React.FC<Props> = ({
  product,
  reviews,
  relatedProducts,
  inWishlist,
  defaultCustomerName = '',
  defaultCustomerPhone = '',
  defaultCustomerEmail = '',
  onClose,
  onAddToBag,
  onToggleWishlist,
  onSubmitReview,
  onSubmitEnquiry,
  onSelectProduct,
}) => {
  const mediaItems = [
    ...product.images.map((url) => ({ type: 'image' as const, url })),
    ...(product.videos ?? []).map((url) => ({ type: 'video' as const, url })),
  ];
  const [activeIdx, setActiveIdx] = useState(0);
  const [qty, setQty] = useState(1);
  const [zoomOrigin, setZoomOrigin] = useState('50% 50%');
  const [zoomed, setZoomed] = useState(false);

  const [revName, setRevName] = useState('');
  const [revRating, setRevRating] = useState(5);
  const [revTitle, setRevTitle] = useState('');
  const [revComment, setRevComment] = useState('');

  // Made-to-Order Quote Enquiry state
  const [enqName, setEnqName] = useState(defaultCustomerName);
  const [enqPhone, setEnqPhone] = useState(defaultCustomerPhone);
  const [enqEmail, setEnqEmail] = useState(defaultCustomerEmail);
  const [enqPurity, setEnqPurity] = useState(product.goldPurity ?? '');
  const [enqWeight, setEnqWeight] = useState('');
  const [enqCustom, setEnqCustom] = useState('');
  const [enqMsg, setEnqMsg] = useState('');
  const [enqSubmitted, setEnqSubmitted] = useState<DesignEnquiry | null>(null);

  const activeMedia = mediaItems[activeIdx] ?? { type: 'image' as const, url: product.images[0] };
  const isOrig = product.department === 'original_gold';
  const productReviews = reviews.filter((r) => r.productId === product.id);

  const handleReviewSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    if (!revName.trim() || !revComment.trim()) return;
    onSubmitReview(product.id, revName.trim(), revRating, revTitle.trim() || 'Verified Review', revComment.trim());
    setRevName('');
    setRevTitle('');
    setRevComment('');
  };

  const handleEnquirySubmit = (e: React.FormEvent) => {
    e.preventDefault();
    if (!enqName.trim() || !enqPhone.trim()) return;
    const saved = onSubmitEnquiry({
      productId: product.id,
      productName: product.name,
      sku: product.sku,
      customerName: enqName.trim(),
      contactNumber: enqPhone.trim(),
      email: enqEmail.trim() || undefined,
      preferredPurity: enqPurity || undefined,
      approxWeight: enqWeight.trim() || undefined,
      customizationNotes: enqCustom.trim() || undefined,
      message: enqMsg.trim() || undefined,
    });
    setEnqSubmitted(saved);
    setEnqWeight('');
    setEnqCustom('');
    setEnqMsg('');
  };

  return (
    <div className="fixed inset-0 z-50 overflow-y-auto bg-[#160C09]/75 p-4 backdrop-blur-xs sm:p-8">
      <div className="mx-auto max-w-[1060px] rounded-xl border border-[#C89B3C]/45 bg-[#FAF7F2] p-6 shadow-2xl sm:p-8">
        <div className="mb-6 flex items-center justify-between border-b border-[#231410]/10 pb-4">
          <div className="text-xs text-[#665852]">
            {isOrig
              ? `Original Gold · Made to Order${product.goldPurity ? ` · ${product.goldPurity}` : ''}`
              : `Imitation Gold · ${product.platingType || '24K Finish'}`} · SKU {product.sku}
          </div>
          <button
            type="button"
            onClick={onClose}
            className="inline-flex items-center gap-1.5 rounded border border-[#231410]/15 bg-white px-3 py-1.5 text-xs font-medium text-[#231410] hover:bg-[#F3ECE1]"
          >
            <X className="h-4 w-4" />
            Close
          </button>
        </div>

        <div className="grid gap-10 lg:grid-cols-2">
          <div>
            {activeMedia.type === 'video' ? (
              <div className="relative aspect-[4/3] overflow-hidden rounded-lg border border-[#231410]/10 bg-[#160C09]">
                <video
                  key={activeMedia.url}
                  src={activeMedia.url}
                  controls
                  playsInline
                  autoPlay
                  muted
                  loop
                  className="h-full w-full object-cover"
                />
              </div>
            ) : (
              <div
                className="relative aspect-[4/3] cursor-zoom-in overflow-hidden rounded-lg border border-[#231410]/10 bg-white"
                onMouseMove={(e) => {
                  const rect = e.currentTarget.getBoundingClientRect();
                  const x = ((e.clientX - rect.left) / rect.width) * 100;
                  const y = ((e.clientY - rect.top) / rect.height) * 100;
                  setZoomOrigin(`${x}% ${y}%`);
                  setZoomed(true);
                }}
                onMouseLeave={() => setZoomed(false)}
              >
                <img
                  src={activeMedia.url}
                  alt={product.name}
                  referrerPolicy="no-referrer"
                  style={{
                    transformOrigin: zoomOrigin,
                    transform: zoomed ? 'scale(1.65)' : 'scale(1)',
                  }}
                  className="h-full w-full object-cover transition-transform duration-200"
                />
              </div>
            )}
            {mediaItems.length > 1 && (
              <div className="mt-3 flex flex-wrap gap-2.5">
                {mediaItems.map((item, i) => (
                  <button
                    key={item.url + i}
                    type="button"
                    onClick={() => {
                      setZoomed(false);
                      setActiveIdx(i);
                    }}
                    className={`relative h-16 w-20 overflow-hidden rounded border-2 ${activeIdx === i ? 'border-[#C89B3C]' : 'border-transparent'}`}
                  >
                    {item.type === 'video' ? (
                      <div className="flex h-full w-full items-center justify-center bg-[#231410] text-[10px] font-semibold tracking-wider uppercase text-[#E2C078]">
                        Video
                      </div>
                    ) : (
                      <img src={item.url} alt="" className="h-full w-full object-cover" referrerPolicy="no-referrer" />
                    )}
                  </button>
                ))}
              </div>
            )}
          </div>

          <div>
            <h2 className="font-display text-3xl leading-tight font-semibold text-[#231410] sm:text-4xl">
              {product.name}
            </h2>

            {isOrig ? (
              <>
                <div className="mt-3 flex flex-wrap items-center gap-3">
                  <span className="font-display text-2xl font-bold text-[#4A0E1B]">Price on Request</span>
                  <span className="rounded border border-[#C89B3C]/50 bg-[#FBF5E6] px-2.5 py-1 text-xs font-semibold tracking-wider uppercase text-[#8B651A]">
                    Made to Order
                  </span>
                </div>
                <p className="mt-4 text-sm leading-relaxed text-[#3C302B]">{product.description}</p>
                <div className="mt-4 rounded-md border border-[#C89B3C]/40 bg-[#FBF7EE] px-4 py-3 text-xs text-[#5A4322]">
                  <strong>RATNAMAHAL – REAL GOLD JEWELLERY:</strong> Made to order · Contact for Customization ({' '}
                  <span className="font-mono-tabular font-semibold">9737988789</span> · Vaghanpole, Ratanpole, Ahmedabad, Gujarat, India).
                </div>

                <div className="mt-5 flex flex-wrap items-center gap-3">
                  <a
                    href="#modalEnquiryForm"
                    className="rounded bg-[#4A0E1B] px-5 py-2.5 text-sm font-semibold text-[#FFFDF9] hover:bg-[#320811]"
                  >
                    Enquire About This Design
                  </a>
                  <a
                    href={`https://wa.me/919737988789?text=${encodeURIComponent(`Hello RATNAMAHAL – REAL GOLD JEWELLERY, I would like to enquire about ${product.name} (SKU: ${product.sku}) for customization and a personalized quotation.`)}`}
                    target="_blank"
                    rel="noopener noreferrer"
                    className="rounded bg-[#1B4D3E] px-4 py-2.5 text-sm font-semibold text-[#FFFDF9] hover:bg-[#143A2E]"
                  >
                    WhatsApp Real Gold
                  </a>
                  <button
                    type="button"
                    onClick={() => onToggleWishlist(product.id)}
                    className="inline-flex items-center gap-1.5 rounded border border-[#231410]/20 bg-white px-4 py-2.5 text-xs font-semibold text-[#4A0E1B]"
                  >
                    <Heart className={`h-4 w-4 ${inWishlist ? 'fill-[#4A0E1B]' : ''}`} />
                    {inWishlist ? 'Saved' : 'Wishlist'}
                  </button>
                </div>

                <div className="mt-6 rounded-lg border border-[#C89B3C]/40 bg-white p-5">
                  <h3 className="font-display mb-3 text-xl font-semibold text-[#231410]">
                    Design Specifications
                  </h3>
                  <div className="divide-y divide-[#231410]/10 text-sm">
                    <div className="flex justify-between py-2">
                      <span className="text-[#665852]">Craftsmanship</span>
                      <span className="font-semibold text-[#4A0E1B]">Made to Order — Original Gold</span>
                    </div>
                    {product.goldPurity && (
                      <div className="flex justify-between py-2">
                        <span className="text-[#665852]">Reference Purity</span>
                        <span className="font-semibold">{product.goldPurity}</span>
                      </div>
                    )}
                    {(product.weightNotes || (product.netGoldWeightGrams && product.netGoldWeightGrams > 0)) && (
                      <div className="flex justify-between py-2">
                        <span className="text-[#665852]">Approx. Weight Reference</span>
                        <span className="font-mono-tabular">{product.weightNotes || `${product.netGoldWeightGrams}g`}</span>
                      </div>
                    )}
                    {product.designStyle && (
                      <div className="flex justify-between py-2">
                        <span className="text-[#665852]">Design Style</span>
                        <span>{product.designStyle}</span>
                      </div>
                    )}
                    {product.hallmarkHuid && (
                      <div className="flex justify-between py-2">
                        <span className="text-[#665852]">Hallmark / HUID</span>
                        <span className="text-right font-medium text-[#231410]">{product.hallmarkHuid}</span>
                      </div>
                    )}
                    {product.certificationInfo && (
                      <div className="flex justify-between py-2">
                        <span className="text-[#665852]">Certification</span>
                        <span className="max-w-[260px] text-right text-xs text-[#231410]">{product.certificationInfo}</span>
                      </div>
                    )}
                  </div>
                </div>
              </>
            ) : (
              <>
                <div className="mt-3 flex flex-wrap items-baseline gap-3">
                  <span className="font-mono-tabular text-2xl font-bold text-[#4A0E1B]">{formatINR(product.price)}</span>
                  {product.compareAtPrice && product.compareAtPrice > product.price && (
                    <span className="font-mono-tabular text-sm text-[#665852] line-through">
                      {formatINR(product.compareAtPrice)}
                    </span>
                  )}
                  <span className="text-xs text-[#665852]">+ {product.gstPercent}% GST at checkout</span>
                </div>

                <p className="mt-4 text-sm leading-relaxed text-[#3C302B]">{product.description}</p>

                <div className={`mt-4 text-xs font-semibold ${product.stockQty > 0 ? 'text-emerald-800' : 'text-red-700'}`}>
                  Availability: {product.stockQty > 0 ? `In Stock (${product.stockQty} available)` : 'Currently Out of Stock'}
                </div>

                <div className="mt-5 flex flex-wrap items-center gap-3">
                  <input
                    type="number"
                    min={1}
                    max={Math.max(1, product.stockQty)}
                    value={qty}
                    onChange={(e) => setQty(Math.max(1, Number(e.target.value) || 1))}
                    className="font-mono-tabular w-20 rounded border border-[#231410]/20 bg-white px-3 py-2.5 text-sm"
                  />
                  <button
                    type="button"
                    disabled={product.stockQty <= 0}
                    onClick={() => onAddToBag(product, qty, false)}
                    className="rounded bg-[#4A0E1B] px-6 py-2.5 text-sm font-semibold text-[#FFFDF9] hover:bg-[#320811] disabled:opacity-50"
                  >
                    Add to Shopping Bag
                  </button>
                  <button
                    type="button"
                    disabled={product.stockQty <= 0}
                    onClick={() => onAddToBag(product, qty, true)}
                    className="rounded border border-[#C89B3C] bg-[#D5AA4D] px-5 py-2.5 text-sm font-semibold text-[#1A0F0A] hover:brightness-105 disabled:opacity-50"
                  >
                    Buy Now
                  </button>
                  <button
                    type="button"
                    onClick={() => onToggleWishlist(product.id)}
                    className="inline-flex items-center gap-1.5 rounded border border-[#231410]/20 bg-white px-4 py-2.5 text-xs font-semibold text-[#4A0E1B]"
                  >
                    <Heart className={`h-4 w-4 ${inWishlist ? 'fill-[#4A0E1B]' : ''}`} />
                    {inWishlist ? 'Saved' : 'Wishlist'}
                  </button>
                </div>

                <div className="mt-6 rounded-lg border border-[#C89B3C]/40 bg-white p-5">
                  <h3 className="font-display mb-3 text-xl font-semibold text-[#231410]">
                    Imitation Craft Specifications
                  </h3>
                  <div className="divide-y divide-[#231410]/10 text-sm">
                    <div className="flex justify-between gap-4 py-2">
                      <span className="text-[#665852]">Base Material</span>
                      <span className="text-right font-medium">{product.imitationMaterial}</span>
                    </div>
                    <div className="flex justify-between gap-4 py-2">
                      <span className="text-[#665852]">Plating Type</span>
                      <span className="text-right font-medium">{product.platingType}</span>
                    </div>
                    <div className="flex justify-between gap-4 py-2">
                      <span className="text-[#665852]">Colour &amp; Finish</span>
                      <span className="text-right">{product.colour}</span>
                    </div>
                    <div className="flex justify-between gap-4 py-2">
                      <span className="text-[#665852]">Size &amp; Weight</span>
                      <span className="text-right">{product.sizeInfo} · {product.imitationWeightGrams}g</span>
                    </div>
                    <div className="flex justify-between gap-4 py-2">
                      <span className="text-[#665852]">Stone Details</span>
                      <span className="text-right">{product.stoneDetails}</span>
                    </div>
                    <div className="py-2 text-xs text-[#4A3E39]">
                      <strong>Care Instructions:</strong> {product.careInstructions}
                    </div>
                  </div>
                </div>
              </>
            )}

            <div className="mt-4 flex items-center gap-2 rounded bg-[#F3ECE1] px-4 py-3 text-xs text-[#3C302B]">
              <ShieldCheck className="h-4 w-4 shrink-0 text-[#4A0E1B]" />
              <span><strong>Delivery &amp; Service:</strong> {product.returnPolicy}</span>
            </div>
          </div>
        </div>

        {/* Bespoke Gold Quote Enquiry Form */}
        {isOrig && (
          <div id="modalEnquiryForm" className="mt-10 rounded-xl border border-[#C89B3C]/50 bg-white p-6">
            <p className="text-xs tracking-[0.12em] uppercase text-[#4A0E1B]">Bespoke Gold Concierge</p>
            <h3 className="font-display mt-1 text-2xl font-semibold text-[#231410]">
              Request a Quote for {product.name}
            </h3>
            {enqSubmitted ? (
              <div className="mt-4 flex items-start gap-3 rounded-lg border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-900">
                <CheckCircle2 className="mt-0.5 h-5 w-5 shrink-0" />
                <div>
                  <strong>Enquiry {enqSubmitted.enquiryNumber} received!</strong> Our gold atelier concierge will contact you at {enqSubmitted.contactNumber} with a tailored quotation.
                </div>
              </div>
            ) : (
              <form onSubmit={handleEnquirySubmit} className="mt-4 grid gap-3">
                <div className="grid gap-3 sm:grid-cols-3">
                  <input
                    type="text"
                    required
                    value={enqName}
                    onChange={(e) => setEnqName(e.target.value)}
                    placeholder="Customer Name *"
                    className="rounded border border-[#231410]/20 px-3 py-2 text-sm"
                  />
                  <input
                    type="tel"
                    required
                    value={enqPhone}
                    onChange={(e) => setEnqPhone(e.target.value)}
                    placeholder="Contact Number *"
                    className="rounded border border-[#231410]/20 px-3 py-2 text-sm"
                  />
                  <input
                    type="email"
                    value={enqEmail}
                    onChange={(e) => setEnqEmail(e.target.value)}
                    placeholder="Email (Optional)"
                    className="rounded border border-[#231410]/20 px-3 py-2 text-sm"
                  />
                </div>
                <div className="grid gap-3 sm:grid-cols-3">
                  <input
                    type="text"
                    readOnly
                    value={`${product.name} (${product.sku})`}
                    className="rounded border border-[#231410]/15 bg-[#FAF7F2] px-3 py-2 text-xs text-[#4A3E39]"
                  />
                  <select
                    value={enqPurity}
                    onChange={(e) => setEnqPurity(e.target.value)}
                    className="rounded border border-[#231410]/20 px-3 py-2 text-sm"
                  >
                    <option value="">Preferred Purity (Discuss)</option>
                    <option value="22K">22K Gold</option>
                    <option value="18K">18K Gold</option>
                    <option value="20K">20K Gold</option>
                    <option value="24K">24K Gold</option>
                  </select>
                  <input
                    type="text"
                    value={enqWeight}
                    onChange={(e) => setEnqWeight(e.target.value)}
                    placeholder="Approx. Weight (e.g. 25g)"
                    className="rounded border border-[#231410]/20 px-3 py-2 text-sm"
                  />
                </div>
                <input
                  type="text"
                  value={enqCustom}
                  onChange={(e) => setEnqCustom(e.target.value)}
                  placeholder="Size or customization requirements (optional)"
                  className="rounded border border-[#231410]/20 px-3 py-2 text-sm"
                />
                <textarea
                  rows={2}
                  value={enqMsg}
                  onChange={(e) => setEnqMsg(e.target.value)}
                  placeholder="Additional message, occasion date, or preferred call time..."
                  className="rounded border border-[#231410]/20 px-3 py-2 text-sm"
                />
                <div>
                  <button type="submit" className="rounded bg-[#4A0E1B] px-6 py-2.5 text-xs font-semibold text-white hover:bg-[#320811]">
                    Submit Quote Enquiry
                  </button>
                </div>
              </form>
            )}
          </div>
        )}

        {/* Customer Reviews */}
        <div className="mt-10 grid gap-8 border-t border-[#231410]/10 pt-8 lg:grid-cols-2">
          <div>
            <h3 className="font-display mb-4 text-2xl font-semibold">Customer Reviews ({productReviews.length})</h3>
            {productReviews.length === 0 ? (
              <p className="text-sm text-[#665852]">Be the first customer to review this creation.</p>
            ) : (
              <div className="space-y-3">
                {productReviews.map((rev) => (
                  <div key={rev.id} className="rounded-lg border border-[#231410]/10 bg-white p-4">
                    <div className="text-sm font-semibold text-[#4A0E1B]">
                      {rev.title} · {rev.rating}/5
                    </div>
                    <p className="mt-1 text-sm text-[#2D221E]">{rev.comment}</p>
                    <div className="mt-2 text-xs text-[#665852]">{rev.reviewerName} · {rev.date}</div>
                  </div>
                ))}
              </div>
            )}
          </div>

          <form onSubmit={handleReviewSubmit} className="space-y-3 rounded-lg border border-[#231410]/10 bg-white p-5">
            <h4 className="font-display text-xl font-semibold">Write a Review</h4>
            <input
              type="text"
              required
              value={revName}
              onChange={(e) => setRevName(e.target.value)}
              placeholder="Your Full Name"
              className="w-full rounded border border-[#231410]/20 px-3 py-2 text-sm"
            />
            <select
              value={revRating}
              onChange={(e) => setRevRating(Number(e.target.value))}
              className="w-full rounded border border-[#231410]/20 px-3 py-2 text-sm"
            >
              <option value={5}>5 Stars — Exceptional</option>
              <option value={4}>4 Stars — Very Good</option>
              <option value={3}>3 Stars — Satisfactory</option>
            </select>
            <input
              type="text"
              value={revTitle}
              onChange={(e) => setRevTitle(e.target.value)}
              placeholder="Headline"
              className="w-full rounded border border-[#231410]/20 px-3 py-2 text-sm"
            />
            <textarea
              rows={2}
              required
              value={revComment}
              onChange={(e) => setRevComment(e.target.value)}
              placeholder="Share your experience with craftsmanship and finish"
              className="w-full rounded border border-[#231410]/20 px-3 py-2 text-sm"
            />
            <button type="submit" className="rounded bg-[#4A0E1B] px-5 py-2 text-xs font-semibold text-white">
              Submit Review
            </button>
          </form>
        </div>

        {relatedProducts.length > 0 && (
          <div className="mt-10 border-t border-[#231410]/10 pt-8">
            <h3 className="font-display mb-4 text-2xl font-semibold">Complementary Creations</h3>
            <div className="grid gap-4 sm:grid-cols-3">
              {relatedProducts.slice(0, 3).map((rp) => (
                <button
                  key={rp.id}
                  type="button"
                  onClick={() => {
                    setActiveIdx(0);
                    setEnqSubmitted(null);
                    onSelectProduct(rp);
                  }}
                  className="flex items-center gap-3 rounded-lg border border-[#231410]/10 bg-white p-3 text-left hover:border-[#C89B3C]"
                >
                  <img src={rp.images[0]} alt={rp.name} className="h-16 w-20 rounded object-cover" referrerPolicy="no-referrer" />
                  <div>
                    <div className="font-display text-base font-semibold text-[#231410]">{rp.name}</div>
                    <div className="font-mono-tabular text-xs font-bold text-[#4A0E1B]">
                      {rp.department === 'original_gold' ? 'Price on Request · Made to Order' : formatINR(rp.price)}
                    </div>
                  </div>
                </button>
              ))}
            </div>
          </div>
        )}
      </div>
    </div>
  );
};
