import React, { useState } from 'react';
import { Trash2, ArrowLeft } from 'lucide-react';
import { CouponItem, formatINR, JewelleryProduct, OrderRecord } from '../data/jewelleryData';

export interface CartEntry {
  product: JewelleryProduct;
  quantity: number;
}

interface Props {
  cart: CartEntry[];
  coupons: CouponItem[];
  onUpdateQty: (productId: number, qty: number) => void;
  onRemoveItem: (productId: number) => void;
  onPlaceOrder: (order: Omit<OrderRecord, 'id' | 'orderNumber' | 'createdAt'>) => OrderRecord;
  onBackToShop: () => void;
}

export const CartCheckoutView: React.FC<Props> = ({
  cart,
  coupons,
  onUpdateQty,
  onRemoveItem,
  onPlaceOrder,
  onBackToShop,
}) => {
  const [couponInput, setCouponInput] = useState('');
  const [appliedCoupon, setAppliedCoupon] = useState<CouponItem | null>(null);
  const [couponMsg, setCouponMsg] = useState('');

  const [name, setName] = useState('');
  const [phone, setPhone] = useState('');
  const [email, setEmail] = useState('');
  const [address, setAddress] = useState('');
  const [city, setCity] = useState('');
  const [state, setState] = useState('');
  const [pincode, setPincode] = useState('');
  const [paymentMethod, setPaymentMethod] = useState<'cod' | 'bank_upi'>('cod');
  const [utr, setUtr] = useState('');
  const [placedOrder, setPlacedOrder] = useState<OrderRecord | null>(null);
  const [formError, setFormError] = useState('');

  const subtotal = cart.reduce((acc, c) => acc + c.product.price * c.quantity, 0);

  let discount = 0;
  if (appliedCoupon && subtotal >= appliedCoupon.minOrder) {
    const eligibleSub = cart
      .filter((c) => appliedCoupon.department === 'all' || c.product.department === appliedCoupon.department)
      .reduce((acc, c) => acc + c.product.price * c.quantity, 0);
    if (eligibleSub > 0) {
      discount =
        appliedCoupon.type === 'percentage'
          ? Math.round((eligibleSub * appliedCoupon.value) / 100)
          : Math.min(eligibleSub, appliedCoupon.value);
      if (appliedCoupon.maxDiscount) {
        discount = Math.min(discount, appliedCoupon.maxDiscount);
      }
    }
  }

  const taxRatio = subtotal > 0 ? Math.max(0, (subtotal - discount) / subtotal) : 1;
  const rawTax = cart.reduce((acc, c) => acc + c.product.price * c.quantity * (c.product.gstPercent / 100), 0);
  const tax = Math.round(rawTax * taxRatio);
  const shipping = subtotal === 0 || subtotal >= 15000 ? 0 : 250;
  const total = Math.max(0, subtotal - discount + tax + shipping);

  const handleApplyCoupon = (e: React.FormEvent) => {
    e.preventDefault();
    const code = couponInput.trim().toUpperCase();
    const found = coupons.find((c) => c.code === code && c.active);
    if (!found) {
      setCouponMsg('Privilege code not found or inactive.');
      setAppliedCoupon(null);
      return;
    }
    if (subtotal < found.minOrder) {
      setCouponMsg(`Minimum order of ${formatINR(found.minOrder)} required for ${found.code}.`);
      return;
    }
    setAppliedCoupon(found);
    setCouponMsg(`Privilege code ${found.code} applied.`);
  };

  const handleCheckout = (e: React.FormEvent) => {
    e.preventDefault();
    setFormError('');
    if (!/^[0-9]{6}$/.test(pincode.trim())) {
      setFormError('Please enter a valid 6-digit PIN code.');
      return;
    }
    if (paymentMethod === 'bank_upi' && utr.trim().length < 6) {
      setFormError('Please enter your 12-digit UTR or bank transaction reference for verification.');
      return;
    }

    const created = onPlaceOrder({
      customerId: null,
      customerName: name.trim(),
      customerEmail: email.trim(),
      customerPhone: phone.trim(),
      shippingAddress: address.trim(),
      city: city.trim(),
      state: state.trim(),
      pincode: pincode.trim(),
      items: cart.map((c) => ({
        name: c.product.name,
        sku: c.product.sku,
        department: c.product.department,
        unitPrice: c.product.price,
        quantity: c.quantity,
        lineTotal: c.product.price * c.quantity,
      })),
      subtotal,
      discount,
      tax,
      shipping,
      total,
      paymentMethod,
      paymentStatus: paymentMethod === 'bank_upi' ? 'verification_pending' : 'pending',
      orderStatus: 'pending',
      transactionReference: paymentMethod === 'bank_upi' ? utr.trim() : undefined,
    });
    setPlacedOrder(created);
  };

  if (placedOrder) {
    return (
      <div className="mx-auto max-w-[720px] px-6 py-16">
        <div className="rounded-xl border border-[#C89B3C]/50 bg-white p-8">
          <p className="text-xs font-semibold tracking-wider uppercase text-[#4A0E1B]">
            {placedOrder.paymentMethod === 'bank_upi' ? 'Payment Reference Logged' : 'Order Logged'}
          </p>
          <h2 className="font-display mt-2 text-3xl font-semibold text-[#231410]">
            Order {placedOrder.orderNumber} Received
          </h2>
          <p className="mt-2 text-sm text-[#4A3E39]">
            {placedOrder.paymentMethod === 'bank_upi'
              ? `Your manual payment reference (${placedOrder.transactionReference}) has been logged for showroom verification. Once confirmed, dispatch begins.`
              : 'Your Cash on Delivery order is queued for showroom confirmation.'}
          </p>
          <div className="mt-6 space-y-2 border-t border-[#231410]/10 pt-4 text-sm">
            <div className="flex justify-between">
              <span>Payable Total</span>
              <span className="font-mono-tabular font-bold text-[#4A0E1B]">{formatINR(placedOrder.total)}</span>
            </div>
            <div className="flex justify-between">
              <span>Order Status</span>
              <span className="font-semibold capitalize">{placedOrder.orderStatus}</span>
            </div>
            <div className="flex justify-between">
              <span>Payment Status</span>
              <span className="capitalize">{placedOrder.paymentStatus.replace('_', ' ')}</span>
            </div>
          </div>
          <button
            type="button"
            onClick={onBackToShop}
            className="mt-6 rounded bg-[#4A0E1B] px-6 py-2.5 text-sm font-semibold text-white"
          >
            Continue Browsing
          </button>
        </div>
      </div>
    );
  }

  return (
    <div className="mx-auto max-w-[min(92vw,1680px)] px-6 py-12">
      <button
        type="button"
        onClick={onBackToShop}
        className="mb-6 inline-flex items-center gap-2 text-sm font-medium text-[#4A0E1B] hover:underline"
      >
        <ArrowLeft className="h-4 w-4" />
        Back to Collections
      </button>
      <h1 className="font-display mb-8 text-4xl font-semibold text-[#231410]">Shopping Bag &amp; Insured Checkout</h1>

      {cart.length === 0 ? (
        <div className="rounded-xl border border-[#231410]/10 bg-white p-12 text-center">
          <h3 className="font-display text-2xl font-semibold">Your Atelier Bag is Empty</h3>
          <p className="mt-2 text-sm text-[#665852]">Select creations from Original Gold or Imitation Gold to proceed.</p>
          <button
            type="button"
            onClick={onBackToShop}
            className="mt-5 rounded bg-[#4A0E1B] px-6 py-2.5 text-sm font-semibold text-white"
          >
            Explore Jewellery
          </button>
        </div>
      ) : (
        <div className="grid items-start gap-8 lg:grid-cols-[1.35fr_1fr]">
          <div className="space-y-6">
            <div className="overflow-hidden rounded-xl border border-[#231410]/10 bg-white">
              <table className="w-full text-left text-sm">
                <thead className="bg-[#F3ECE1] text-xs font-semibold text-[#231410]">
                  <tr>
                    <th className="px-4 py-3">Creation</th>
                    <th className="px-4 py-3">Qty</th>
                    <th className="px-4 py-3 text-right">Total</th>
                    <th className="px-4 py-3"></th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-[#231410]/10">
                  {cart.map(({ product, quantity }) => (
                    <tr key={product.id}>
                      <td className="px-4 py-3.5">
                        <div className="flex items-center gap-3">
                          <img
                            src={product.images[0]}
                            alt={product.name}
                            className="h-12 w-16 rounded object-cover"
                            referrerPolicy="no-referrer"
                          />
                          <div>
                            <div className="font-semibold text-[#231410]">{product.name}</div>
                            <div className="font-mono-tabular text-xs text-[#665852]">
                              {product.department === 'original_gold' ? `${product.goldPurity} Gold` : 'Imitation'} · {formatINR(product.price)}
                            </div>
                          </div>
                        </div>
                      </td>
                      <td className="px-4 py-3.5">
                        <input
                          type="number"
                          min={1}
                          max={Math.max(1, product.stockQty)}
                          value={quantity}
                          onChange={(e) => onUpdateQty(product.id, Math.max(1, Number(e.target.value) || 1))}
                          className="font-mono-tabular w-16 rounded border border-[#231410]/20 px-2 py-1 text-sm"
                        />
                      </td>
                      <td className="font-mono-tabular px-4 py-3.5 text-right font-semibold text-[#4A0E1B]">
                        {formatINR(product.price * quantity)}
                      </td>
                      <td className="px-4 py-3.5 text-right">
                        <button
                          type="button"
                          onClick={() => onRemoveItem(product.id)}
                          aria-label={`Remove ${product.name}`}
                          className="text-red-700 hover:text-red-900"
                        >
                          <Trash2 className="h-4 w-4" />
                        </button>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>

            <form onSubmit={handleCheckout} id="checkoutForm" className="space-y-4 rounded-xl border border-[#231410]/10 bg-white p-6">
              <h3 className="font-display text-2xl font-semibold">Delivery &amp; Payment Verification</h3>
              {formError && <div className="rounded border border-red-200 bg-red-50 p-3 text-xs text-red-800">{formError}</div>}
              <div className="grid gap-4 sm:grid-cols-2">
                <div>
                  <label className="mb-1 block text-xs font-medium">Recipient Name</label>
                  <input required value={name} onChange={(e) => setName(e.target.value)} className="w-full rounded border border-[#231410]/20 px-3 py-2 text-sm" />
                </div>
                <div>
                  <label className="mb-1 block text-xs font-medium">Mobile Number</label>
                  <input required value={phone} onChange={(e) => setPhone(e.target.value)} className="w-full rounded border border-[#231410]/20 px-3 py-2 text-sm" />
                </div>
              </div>
              <div>
                <label className="mb-1 block text-xs font-medium">Email</label>
                <input type="email" required value={email} onChange={(e) => setEmail(e.target.value)} className="w-full rounded border border-[#231410]/20 px-3 py-2 text-sm" />
              </div>
              <div>
                <label className="mb-1 block text-xs font-medium">Shipping Address</label>
                <input required value={address} onChange={(e) => setAddress(e.target.value)} className="w-full rounded border border-[#231410]/20 px-3 py-2 text-sm" />
              </div>
              <div className="grid gap-3 sm:grid-cols-3">
                <input required value={city} onChange={(e) => setCity(e.target.value)} placeholder="City" className="rounded border border-[#231410]/20 px-3 py-2 text-sm" />
                <input required value={state} onChange={(e) => setState(e.target.value)} placeholder="State" className="rounded border border-[#231410]/20 px-3 py-2 text-sm" />
                <input required value={pincode} onChange={(e) => setPincode(e.target.value)} placeholder="6-digit PIN" className="font-mono-tabular rounded border border-[#231410]/20 px-3 py-2 text-sm" />
              </div>

              <div className="border-t border-[#231410]/10 pt-4">
                <div className="mb-2 text-sm font-semibold">Payment Method</div>
                <div className="grid gap-3 sm:grid-cols-2">
                  <label className="flex cursor-pointer items-start gap-2.5 rounded border border-[#231410]/15 p-3 text-sm">
                    <input type="radio" checked={paymentMethod === 'cod'} onChange={() => setPaymentMethod('cod')} className="mt-1" />
                    <div>
                      <div className="font-semibold">Cash on Delivery</div>
                      <div className="text-xs text-[#665852]">Insured doorstep handover</div>
                    </div>
                  </label>
                  <label className="flex cursor-pointer items-start gap-2.5 rounded border border-[#231410]/15 p-3 text-sm">
                    <input type="radio" checked={paymentMethod === 'bank_upi'} onChange={() => setPaymentMethod('bank_upi')} className="mt-1" />
                    <div>
                      <div className="font-semibold">Manual Bank / UPI Transfer</div>
                      <div className="text-xs text-[#665852]">Submit UTR for showroom verification</div>
                    </div>
                  </label>
                </div>

                {paymentMethod === 'bank_upi' && (
                  <div className="mt-3 rounded border border-[#C89B3C]/40 bg-[#FAF7F2] p-4 text-xs">
                    <div><strong>Account:</strong> RatnaMahal Heritage Jewels Pvt. Ltd. · IFSC SBIN0000656</div>
                    <div className="mt-1"><strong>UPI ID:</strong> ratnamahal@sbi</div>
                    <input
                      type="text"
                      value={utr}
                      onChange={(e) => setUtr(e.target.value)}
                      placeholder="Enter 12-digit UTR / IMPS Transaction Reference *"
                      className="font-mono-tabular mt-3 w-full rounded border border-[#231410]/25 bg-white px-3 py-2 text-sm"
                    />
                  </div>
                )}
              </div>
            </form>
          </div>

          <div className="rounded-xl border border-[#C89B3C]/50 bg-white p-6">
            <h3 className="font-display mb-4 text-2xl font-semibold">Order Summary</h3>
            <form onSubmit={handleApplyCoupon} className="mb-4 flex gap-2">
              <input
                type="text"
                value={couponInput}
                onChange={(e) => setCouponInput(e.target.value)}
                placeholder="Try ROYAL10 or UTSAV2500"
                className="w-full rounded border border-[#231410]/20 px-3 py-2 text-sm"
              />
              <button type="submit" className="rounded border border-[#C89B3C] px-4 py-2 text-xs font-semibold text-[#4A0E1B]">
                Apply
              </button>
            </form>
            {couponMsg && <p className="mb-3 text-xs text-[#4A0E1B]">{couponMsg}</p>}

            <div className="space-y-2.5 border-t border-[#231410]/10 pt-4 text-sm">
              <div className="flex justify-between">
                <span>Subtotal</span>
                <span className="font-mono-tabular">{formatINR(subtotal)}</span>
              </div>
              {discount > 0 && (
                <div className="flex justify-between text-emerald-800">
                  <span>Privilege Discount ({appliedCoupon?.code})</span>
                  <span className="font-mono-tabular">-{formatINR(discount)}</span>
                </div>
              )}
              <div className="flex justify-between">
                <span>Applicable GST</span>
                <span className="font-mono-tabular">{formatINR(tax)}</span>
              </div>
              <div className="flex justify-between">
                <span>Insured Shipping</span>
                <span className="font-mono-tabular">{shipping > 0 ? formatINR(shipping) : 'Complimentary'}</span>
              </div>
              <div className="flex justify-between border-t border-[#231410]/10 pt-3 text-lg font-bold text-[#4A0E1B]">
                <span>Grand Total</span>
                <span className="font-mono-tabular">{formatINR(total)}</span>
              </div>
            </div>

            <button
              type="submit"
              form="checkoutForm"
              className="mt-6 w-full rounded bg-[#4A0E1B] py-3 text-sm font-semibold text-white hover:bg-[#320811]"
            >
              Place Atelier Order
            </button>
          </div>
        </div>
      )}
    </div>
  );
};
