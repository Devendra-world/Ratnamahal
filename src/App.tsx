import { useEffect, useMemo, useState } from 'react';
import {
  CAMPAIGN_IMAGES,
  CATEGORIES,
  CouponItem,
  Department,
  DesignEnquiry,
  GoldPurity,
  GoldRate,
  INITIAL_COUPONS,
  INITIAL_GOLD_RATES,
  INITIAL_ORDERS,
  INITIAL_PRODUCTS,
  INITIAL_REVIEWS,
  JewelleryProduct,
  OrderRecord,
  ReviewItem,
  TESTIMONIALS,
} from './data/jewelleryData';
import { JewelryAd3D } from './components/JewelryAd3D';
import { ProductCard } from './components/ProductCard';
import { ProductDetailModal } from './components/ProductDetailModal';
import { CartEntry, CartCheckoutView } from './components/CartCheckoutView';
import { CustomerAccount, CustomerPortal, CustomerPortalTab } from './components/CustomerPortal';
import { AdminPortal } from './components/AdminPortal';
import { GoldRateMode } from './utils/liveGoldRates';
import { Menu, Search, X } from 'lucide-react';

type ViewMode = 'home' | 'shop' | 'cart' | 'account' | 'admin';

function resolveInitialRoute(): { view: ViewMode; tab: CustomerPortalTab; adminSetup: boolean } {
  if (typeof window === 'undefined') return { view: 'home', tab: 'overview', adminSetup: false };
  const path = window.location.pathname.toLowerCase();
  const hash = window.location.hash.toLowerCase();

  if (hash === '#admin' || hash.startsWith('#admin/') || path === '/admin' || path.startsWith('/admin/')) {
    const isSetup = hash.includes('setup') || path.includes('setup-admin');
    return { view: 'admin', tab: 'overview', adminSetup: isSetup };
  }
  if (hash === '#signin' || hash === '#login' || path.endsWith('/login') || path.endsWith('/login.php')) {
    return { view: 'account', tab: 'signin', adminSetup: false };
  }
  if (hash === '#register' || path.endsWith('/register') || path.endsWith('/register.php')) {
    return { view: 'account', tab: 'register', adminSetup: false };
  }
  if (
    hash === '#reset-password' ||
    hash === '#forgot-password' ||
    path.endsWith('/forgot-password') ||
    path.endsWith('/forgot-password.php')
  ) {
    return { view: 'account', tab: 'reset', adminSetup: false };
  }
  if (hash === '#wishlist' || path.endsWith('/wishlist') || path.endsWith('/wishlist.php')) {
    return { view: 'account', tab: 'wishlist', adminSetup: false };
  }
  if (hash === '#orders' || path.endsWith('/orders') || path.endsWith('/orders.php')) {
    return { view: 'account', tab: 'orders', adminSetup: false };
  }
  if (hash === '#account' || path.endsWith('/account') || path.endsWith('/account.php')) {
    return { view: 'account', tab: 'overview', adminSetup: false };
  }
  if (hash === '#cart' || path.endsWith('/cart') || path.endsWith('/cart.php') || path.endsWith('/checkout') || path.endsWith('/checkout.php')) {
    return { view: 'cart', tab: 'overview', adminSetup: false };
  }
  if (hash === '#shop' || path.endsWith('/shop') || path.endsWith('/shop.php')) {
    return { view: 'shop', tab: 'overview', adminSetup: false };
  }
  return { view: 'home', tab: 'overview', adminSetup: false };
}

export default function App() {
  const initialRoute = useMemo(() => resolveInitialRoute(), []);
  const [view, setView] = useState<ViewMode>(initialRoute.view);
  const [adminSetupRoute, setAdminSetupRoute] = useState<boolean>(initialRoute.adminSetup);
  const [mobileMenuOpen, setMobileMenuOpen] = useState(false);

  // Interactive catalog, bag, wishlist & customer account state
  const [products, setProducts] = useState<JewelleryProduct[]>(INITIAL_PRODUCTS);
  const [goldRateMode, setGoldRateMode] = useState<GoldRateMode>(() => {
    try {
      return sessionStorage.getItem('rm_gold_rate_mode') === 'manual' ? 'manual' : 'live_online';
    } catch {
      return 'live_online';
    }
  });
  const [goldPremiumPct, setGoldPremiumPct] = useState<number>(() => {
    try {
      const val = Number(sessionStorage.getItem('rm_gold_premium_pct') || '0');
      return Number.isFinite(val) ? val : 0;
    } catch {
      return 0;
    }
  });
  const [goldRates, setGoldRates] = useState<GoldRate[]>(INITIAL_GOLD_RATES);
  const [enquiries, setEnquiries] = useState<DesignEnquiry[]>([]);
  const [coupons, setCoupons] = useState<CouponItem[]>(INITIAL_COUPONS);
  const [orders, setOrders] = useState<OrderRecord[]>(INITIAL_ORDERS);
  const [reviews, setReviews] = useState<ReviewItem[]>(INITIAL_REVIEWS);
  const [cart, setCart] = useState<CartEntry[]>([]);
  const [wishlistIds, setWishlistIds] = useState<number[]>([]);
  const [selectedProduct, setSelectedProduct] = useState<JewelleryProduct | null>(null);
  const [accountTab, setAccountTab] = useState<CustomerPortalTab>(initialRoute.tab);
  const [accounts, setAccounts] = useState<CustomerAccount[]>(() => {
    try {
      const saved = sessionStorage.getItem('ratnamahal_accounts');
      return saved ? (JSON.parse(saved) as CustomerAccount[]) : [];
    } catch {
      return [];
    }
  });
  const [currentCustomerId, setCurrentCustomerId] = useState<number | null>(() => {
    try {
      const raw = sessionStorage.getItem('ratnamahal_active_customer_id');
      return raw ? Number(raw) : null;
    } catch {
      return null;
    }
  });

  const currentCustomer = useMemo(
    () => accounts.find((a) => a.id === currentCustomerId) ?? null,
    [accounts, currentCustomerId]
  );

  useEffect(() => {
    try {
      sessionStorage.setItem('ratnamahal_accounts', JSON.stringify(accounts));
      if (currentCustomerId !== null) {
        sessionStorage.setItem('ratnamahal_active_customer_id', String(currentCustomerId));
      } else {
        sessionStorage.removeItem('ratnamahal_active_customer_id');
      }
    } catch {
      // Ignore storage quota errors
    }
  }, [accounts, currentCustomerId]);

  useEffect(() => {
    try {
      sessionStorage.setItem('rm_gold_rate_mode', goldRateMode);
      sessionStorage.setItem('rm_gold_premium_pct', String(goldPremiumPct));
    } catch {
      // Ignore storage quota errors
    }
  }, [goldRateMode, goldPremiumPct]);

  useEffect(() => {
    const onHashOrPop = () => {
      const next = resolveInitialRoute();
      if (next.view !== 'home' || window.location.hash === '') {
        setView(next.view);
        setAccountTab(next.tab);
        setAdminSetupRoute(next.adminSetup);
      }
    };
    window.addEventListener('hashchange', onHashOrPop);
    window.addEventListener('popstate', onHashOrPop);
    return () => {
      window.removeEventListener('hashchange', onHashOrPop);
      window.removeEventListener('popstate', onHashOrPop);
    };
  }, []);

  const openPortal = (tab: CustomerPortalTab) => {
    setAccountTab(tab);
    setView('account');
    setMobileMenuOpen(false);
    window.scrollTo({ top: 0, behavior: 'smooth' });
  };

  const activeWishlistIds = wishlistIds;

  // Shop Filters
  const [deptFilter, setDeptFilter] = useState<'all' | Department>('all');
  const [categoryFilter, setCategoryFilter] = useState<string>('all');
  const [purityFilter, setPurityFilter] = useState<'all' | GoldPurity>('all');
  const [searchQuery, setSearchQuery] = useState('');
  const [sortBy, setSortBy] = useState<'newest' | 'popular' | 'price_asc' | 'price_desc'>('newest');
  const [newsletterEmail, setNewsletterEmail] = useState('');
  const [newsletterSaved, setNewsletterSaved] = useState(false);

  const totalBagCount = cart.reduce((sum, item) => sum + item.quantity, 0);

  const filteredProducts = useMemo(() => {
    const q = searchQuery.trim().toLowerCase();
    const list = products.filter((p) => {
      if (!p.isActive) return false;
      if (deptFilter !== 'all' && p.department !== deptFilter) return false;
      if (categoryFilter !== 'all' && p.category !== categoryFilter) return false;
      if (purityFilter !== 'all' && p.goldPurity !== purityFilter) return false;
      if (q && !p.name.toLowerCase().includes(q) && !p.sku.toLowerCase().includes(q) && !p.category.toLowerCase().includes(q)) {
        return false;
      }
      return true;
    });
    return [...list].sort((a, b) => {
      if (sortBy === 'price_asc') {
        const aImit = a.department === 'imitation_gold' ? 0 : 1;
        const bImit = b.department === 'imitation_gold' ? 0 : 1;
        if (aImit !== bImit) return aImit - bImit;
        return a.price - b.price;
      }
      if (sortBy === 'price_desc') {
        const aImit = a.department === 'imitation_gold' ? 0 : 1;
        const bImit = b.department === 'imitation_gold' ? 0 : 1;
        if (aImit !== bImit) return aImit - bImit;
        return b.price - a.price;
      }
      if (sortBy === 'popular') return Number(b.isBestseller) - Number(a.isBestseller);
      return b.id - a.id;
    });
  }, [products, deptFilter, categoryFilter, purityFilter, searchQuery, sortBy]);

  const handleAddToBag = (product: JewelleryProduct, qty = 1, buyNow = false) => {
    if (product.department === 'original_gold') {
      setSelectedProduct(product);
      return;
    }
    setCart((prev) => {
      const existing = prev.find((c) => c.product.id === product.id);
      if (existing) {
        return prev.map((c) =>
          c.product.id === product.id ? { ...c, quantity: Math.min(product.stockQty, c.quantity + qty) } : c
        );
      }
      return [...prev, { product, quantity: Math.min(product.stockQty, qty) }];
    });
    if (buyNow) {
      setSelectedProduct(null);
      setView('cart');
    }
  };

  const handleSubmitEnquiry = (
    payload: Omit<DesignEnquiry, 'id' | 'enquiryNumber' | 'status' | 'createdAt'>
  ): DesignEnquiry => {
    const created: DesignEnquiry = {
      ...payload,
      id: Date.now(),
      enquiryNumber: `ENQ-${new Date().toISOString().slice(0, 10).replace(/-/g, '')}-${Math.floor(1000 + Math.random() * 9000)}`,
      status: 'new',
      createdAt: new Date().toLocaleString('en-IN'),
    };
    setEnquiries((prev) => [created, ...prev]);
    return created;
  };

  const handleToggleWishlist = (id: number) => {
    setWishlistIds((prev) => (prev.includes(id) ? prev.filter((x) => x !== id) : [...prev, id]));
  };

  const handlePlaceOrder = (payload: Omit<OrderRecord, 'id' | 'orderNumber' | 'createdAt'>): OrderRecord => {
    const newOrder: OrderRecord = {
      ...payload,
      customerId: currentCustomer ? currentCustomer.id : null,
      id: Date.now(),
      orderNumber: `RM-${new Date().toISOString().slice(0, 10).replace(/-/g, '')}-${Math.floor(1000 + Math.random() * 9000)}`,
      createdAt: new Date().toLocaleString('en-IN'),
    };
    setOrders((prev) => [newOrder, ...prev]);
    setProducts((prev) =>
      prev.map((p) => {
        const bought = cart.find((c) => c.product.id === p.id);
        return bought ? { ...p, stockQty: Math.max(0, p.stockQty - bought.quantity) } : p;
      })
    );
    setCart([]);
    return newOrder;
  };

  const handleSubmitReview = (productId: number, reviewerName: string, rating: number, title: string, comment: string) => {
    setReviews((prev) => [
      { id: Date.now(), productId, reviewerName, rating, title, comment, date: 'Just now' },
      ...prev,
    ]);
  };

  const navigateToShop = (dept: 'all' | Department, category = 'all') => {
    setDeptFilter(dept);
    setCategoryFilter(category);
    setView('shop');
    window.scrollTo({ top: 0, behavior: 'smooth' });
  };

  if (view === 'admin') {
    return (
      <AdminPortal
        initialSetupRoute={adminSetupRoute}
        products={products}
        onUpdateProducts={setProducts}
        goldRates={goldRates}
        onUpdateGoldRates={setGoldRates}
        goldRateMode={goldRateMode}
        onChangeGoldRateMode={setGoldRateMode}
        goldPremiumPct={goldPremiumPct}
        onChangeGoldPremiumPct={setGoldPremiumPct}
        orders={orders}
        onUpdateOrders={setOrders}
        coupons={coupons}
        onUpdateCoupons={setCoupons}
        enquiries={enquiries}
        onUpdateEnquiries={setEnquiries}
        customers={accounts}
        onBackToStorefront={() => {
          if (window.location.hash.startsWith('#admin') || window.location.pathname.startsWith('/admin')) {
            window.history.replaceState(null, '', '/');
          }
          setAdminSetupRoute(false);
          setView('home');
        }}
      />
    );
  }

  return (
    <div className="min-h-screen bg-[#FAF7F2] text-[#1F1613]">
      {/* Strict 3-Zone Top Bar */}
      <header className="sticky top-0 z-40 border-b border-[#231410]/10 bg-[#FAF7F2]/95 backdrop-blur-md">
        <div className="mx-auto flex h-[72px] max-w-[min(92vw,1680px)] items-center justify-between gap-8 px-6">
          <button
            type="button"
            onClick={() => setView('home')}
            className="flex shrink-0 flex-col items-start text-left leading-none whitespace-nowrap"
          >
            <span className="font-display text-2xl font-bold tracking-[0.12em] text-[#4A0E1B]">RATNAMAHAL</span>
            <span className="mt-0.5 text-[9px] font-semibold tracking-[0.22em] uppercase text-[#8B651A]">ROYAL JEWELLERY HOUSE</span>
          </button>

          <nav className="hidden items-center gap-7 text-sm font-medium text-[#1F1613] md:flex" aria-label="Main Navigation">
            <button
              type="button"
              onClick={() => navigateToShop('original_gold')}
              className="shrink-0 whitespace-nowrap hover:text-[#4A0E1B]"
            >
              Real Gold
            </button>
            <button
              type="button"
              onClick={() => navigateToShop('imitation_gold')}
              className="shrink-0 whitespace-nowrap hover:text-[#4A0E1B]"
            >
              Imitation Jewellery
            </button>
            <button
              type="button"
              onClick={() => navigateToShop('all')}
              className="shrink-0 whitespace-nowrap hover:text-[#4A0E1B]"
            >
              Collections
            </button>
            <button
              type="button"
              onClick={() => {
                setAccountTab('wishlist');
                setView('account');
              }}
              className="shrink-0 whitespace-nowrap hover:text-[#4A0E1B]"
            >
              Wishlist ({activeWishlistIds.length})
            </button>
          </nav>

          <div className="flex shrink-0 items-center gap-2.5">
            {currentCustomer ? (
              <button
                type="button"
                onClick={() => openPortal('overview')}
                className="hidden rounded px-3 py-2 text-xs font-medium text-[#1F1613] whitespace-nowrap shrink-0 hover:bg-[#F3ECE1] hover:text-[#4A0E1B] sm:inline-flex"
              >
                Account
              </button>
            ) : (
              <button
                type="button"
                onClick={() => openPortal('signin')}
                className="hidden rounded px-3 py-2 text-xs font-medium text-[#1F1613] whitespace-nowrap shrink-0 hover:bg-[#F3ECE1] hover:text-[#4A0E1B] sm:inline-flex"
              >
                Sign In
              </button>
            )}
            <button
              type="button"
              onClick={() => setView('cart')}
              className="rounded bg-[#4A0E1B] px-5 py-2 text-xs font-semibold text-[#FFFDF9] whitespace-nowrap shrink-0 transition-colors hover:bg-[#320811]"
            >
              Bag (<span className="font-mono-tabular">{totalBagCount}</span>)
            </button>
            <button
              type="button"
              onClick={() => setMobileMenuOpen((v) => !v)}
              aria-label="Toggle Menu"
              className="rounded border border-[#231410]/15 p-2 md:hidden"
            >
              {mobileMenuOpen ? <X className="h-5 w-5" /> : <Menu className="h-5 w-5" />}
            </button>
          </div>
        </div>

        {mobileMenuOpen && (
          <div className="grid gap-3 border-t border-[#231410]/10 bg-[#FAF7F2] px-6 py-4 text-sm font-medium md:hidden">
            <button type="button" onClick={() => { navigateToShop('original_gold'); setMobileMenuOpen(false); }} className="text-left">Original Gold</button>
            <button type="button" onClick={() => { navigateToShop('imitation_gold'); setMobileMenuOpen(false); }} className="text-left">Imitation Gold</button>
            <button type="button" onClick={() => { navigateToShop('all'); setMobileMenuOpen(false); }} className="text-left">All Creations</button>
            <button type="button" onClick={() => openPortal('wishlist')} className="text-left">
              Wishlist ({activeWishlistIds.length})
            </button>
            {currentCustomer ? (
              <button type="button" onClick={() => openPortal('overview')} className="text-left">
                Customer Account
              </button>
            ) : (
              <>
                <button type="button" onClick={() => openPortal('signin')} className="text-left">
                  Sign In
                </button>
                <button type="button" onClick={() => openPortal('reset')} className="text-left">
                  Reset Password
                </button>
              </>
            )}
          </div>
        )}
      </header>

      {view === 'home' && (
        <>
          {/* Luxury Hero Campaign */}
          <section className="relative flex min-h-[580px] items-center overflow-hidden bg-[#231410]">
            <img
              src={CAMPAIGN_IMAGES.heroBride}
              alt="Royal Indian bride wearing 22K Kundan gold choker necklace and jhumkas"
              className="absolute inset-0 h-full w-full object-cover object-[center_20%]"
              referrerPolicy="no-referrer"
            />
            <div
              className="absolute inset-0"
              style={{
                background:
                  'linear-gradient(90deg, rgba(26, 12, 10, 0.90) 0%, rgba(45, 10, 18, 0.65) 52%, rgba(26, 12, 10, 0.16) 100%)',
              }}
            />
            <div className="relative z-10 mx-auto w-full max-w-[min(92vw,1680px)] px-6 py-20 text-[#FFFDF9]">
              <div className="max-w-[620px]">
                <p className="mb-3 text-xs font-medium tracking-[0.18em] uppercase text-[#E2C078]">
                  ROYAL JEWELLERY HOUSE · ONLINE STORE
                </p>
                <h1 className="font-display text-4xl leading-[1.08] font-semibold text-balance sm:text-6xl">
                  The Art of Timeless Elegance.
                </h1>
                <p className="mt-5 max-w-[52ch] text-base text-[#FFFDF9]/85">
                  A premium online jewellery destination offering genuine gold jewellery designs on a made-to-order basis and a curated collection of imitation jewellery.
                </p>
                <div className="mt-8 flex flex-wrap gap-3.5">
                  <button
                    type="button"
                    onClick={() => navigateToShop('original_gold')}
                    className="rounded border border-[#C89B3C] bg-gradient-to-br from-[#D5AA4D] to-[#B6872C] px-6 py-3 text-sm font-semibold text-[#1A0F0A] transition-transform hover:-translate-y-0.5"
                  >
                    Explore Real Gold Designs
                  </button>
                  <button
                    type="button"
                    onClick={() => navigateToShop('imitation_gold')}
                    className="rounded border border-[#E2C078]/65 px-6 py-3 text-sm font-semibold text-[#FFFDF9] transition-colors hover:bg-white/10"
                  >
                    Shop Imitation Online
                  </button>
                </div>
              </div>
            </div>
          </section>

          {/* Two Distinct Jewellery Divisions */}
          <section className="py-16">
            <div className="mx-auto grid max-w-[min(92vw,1680px)] gap-7 px-6 md:grid-cols-2">
              <div className="grid overflow-hidden rounded-xl border border-[#C89B3C]/40 bg-white sm:grid-cols-2">
                <div className="flex flex-col justify-between p-7">
                  <div>
                    <p className="text-[11px] font-semibold tracking-[0.12em] uppercase text-[#4A0E1B]">Made to Order · Price on Request</p>
                    <h2 className="font-display mt-1 text-2xl font-semibold text-[#231410]">RATNAMAHAL – REAL GOLD JEWELLERY</h2>
                    <p className="mt-2 text-sm text-[#4A3E39]">
                      Discover timeless gold jewellery designs crafted to reflect your individuality. Our real gold jewellery is available on a made-to-order basis. Contact us to enquire about a design, discuss customization and receive a personalized quotation.
                    </p>
                    <div className="mt-3 border-t border-[#231410]/10 pt-2.5 text-xs text-[#665852]">
                      <div><strong>Phone:</strong> <span className="font-mono-tabular font-semibold text-[#4A0E1B]">9737988789</span></div>
                      <div className="mt-0.5"><strong>Location:</strong> Vaghanpole, Ratanpole, Ahmedabad, Gujarat, India</div>
                    </div>
                  </div>
                  <div className="mt-5 flex flex-wrap gap-2">
                    <button
                      type="button"
                      onClick={() => navigateToShop('original_gold')}
                      className="rounded bg-[#4A0E1B] px-4 py-2 text-xs font-semibold text-white hover:bg-[#320811]"
                    >
                      Enquire About a Design
                    </button>
                    <a
                      href="https://wa.me/919737988789?text=Hello%20RATNAMAHAL%20%E2%80%93%20REAL%20GOLD%20JEWELLERY%2C%20I%20would%20like%20to%20enquire%20about%20a%20made-to-order%20gold%20design."
                      target="_blank"
                      rel="noopener noreferrer"
                      className="rounded bg-[#1B4D3E] px-4 py-2 text-xs font-semibold text-white hover:bg-[#143A2E]"
                    >
                      WhatsApp
                    </a>
                  </div>
                </div>
                <img src={CAMPAIGN_IMAGES.necklace} alt="RATNAMAHAL – REAL GOLD JEWELLERY" className="h-full min-h-[240px] w-full object-cover" referrerPolicy="no-referrer" />
              </div>

              <div className="grid overflow-hidden rounded-xl border border-[#C89B3C]/40 bg-white sm:grid-cols-2">
                <div className="flex flex-col justify-between p-7">
                  <div>
                    <p className="text-[11px] font-semibold tracking-[0.12em] uppercase text-[#4A0E1B]">Online Store · Shop Online</p>
                    <h2 className="font-display mt-1 text-2xl font-semibold text-[#231410]">RATNAMAHAL – IMITATION JEWELLERY</h2>
                    <p className="mt-2 text-sm text-[#4A3E39]">
                      Explore our curated collection of elegant imitation jewellery, featuring beautiful designs for everyday styling, celebrations and special occasions. Discover your favourite designs through our online store.
                    </p>
                    <div className="mt-3 space-y-1 border-t border-[#231410]/10 pt-2.5 text-xs text-[#665852]">
                      <div>
                        <strong>Devendra Patadiya:</strong> <span className="font-mono-tabular font-semibold text-[#4A0E1B]">9106187776</span>{' '}
                        · <a href="https://wa.me/919106187776?text=Hello%20Devendra%20Patadiya%2C%20I%20would%20like%20to%20enquire%20about%20RATNAMAHAL%20%E2%80%93%20IMITATION%20JEWELLERY." target="_blank" rel="noopener noreferrer" className="font-semibold text-[#1B4D3E] underline">WhatsApp</a>
                      </div>
                      <div>
                        <strong>Devashish Modi:</strong> <span className="font-mono-tabular font-semibold text-[#4A0E1B]">9265643180</span>{' '}
                        · <a href="https://wa.me/919265643180?text=Hello%20Devashish%20Modi%2C%20I%20would%20like%20to%20enquire%20about%20RATNAMAHAL%20%E2%80%93%20IMITATION%20JEWELLERY." target="_blank" rel="noopener noreferrer" className="font-semibold text-[#1B4D3E] underline">WhatsApp</a>
                      </div>
                    </div>
                  </div>
                  <button
                    type="button"
                    onClick={() => navigateToShop('imitation_gold')}
                    className="mt-5 w-fit rounded border border-[#C89B3C] bg-[#D5AA4D] px-5 py-2 text-xs font-semibold text-[#1A0F0A]"
                  >
                    Shop Imitation Online
                  </button>
                </div>
                <img src={CAMPAIGN_IMAGES.imitationSet} alt="RATNAMAHAL – IMITATION JEWELLERY" className="h-full min-h-[240px] w-full object-cover" referrerPolicy="no-referrer" />
              </div>
            </div>
          </section>

          {/* 3D Jewellery Advertisement Experience */}
          <JewelryAd3D onSelectCategory={(cat) => navigateToShop('all', cat)} />

          {/* Jewellery Categories */}
          <section className="py-16">
            <div className="mx-auto max-w-[min(92vw,1680px)] px-6">
              <div className="mb-8 flex flex-wrap items-end justify-between gap-4">
                <div>
                  <p className="text-xs tracking-[0.12em] uppercase text-[#4A0E1B]">Curated Silhouettes</p>
                  <h2 className="font-display text-4xl font-semibold text-[#231410]">Explore Jewellery Categories</h2>
                </div>
                <button
                  type="button"
                  onClick={() => navigateToShop('all')}
                  className="rounded border border-[#C89B3C]/60 px-5 py-2 text-xs font-semibold text-[#4A0E1B] hover:bg-[#F7EFE0]"
                >
                  View All Creations
                </button>
              </div>
              <div className="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                {CATEGORIES.map((cat) => (
                  <button
                    key={cat.id}
                    type="button"
                    onClick={() => navigateToShop(cat.department === 'both' ? 'all' : cat.department, cat.name)}
                    className="group relative aspect-[4/3] overflow-hidden rounded-lg border border-[#231410]/10 text-left"
                  >
                    <img
                      src={cat.image}
                      alt={cat.name}
                      loading="lazy"
                      referrerPolicy="no-referrer"
                      className="h-full w-full object-cover transition-transform duration-500 group-hover:scale-105"
                    />
                    <div
                      className="absolute inset-0 flex flex-col justify-end p-5 text-[#FFFDF9]"
                      style={{ background: 'linear-gradient(180deg, transparent 35%, rgba(26, 12, 10, 0.88) 100%)' }}
                    >
                      <span className="text-[11px] tracking-wider uppercase text-[#E2C078]">
                        {cat.department === 'original_gold' ? 'Original Gold' : cat.department === 'imitation_gold' ? 'Imitation Gold' : 'Both Departments'}
                      </span>
                      <span className="font-display mt-0.5 text-2xl font-semibold">{cat.name}</span>
                    </div>
                  </button>
                ))}
              </div>
            </div>
          </section>

          {/* Featured Royal Creations */}
          <section className="bg-[#F3ECE1] py-16">
            <div className="mx-auto max-w-[min(92vw,1680px)] px-6">
              <div className="mb-8 flex flex-wrap items-end justify-between gap-4">
                <div>
                  <p className="text-xs tracking-[0.12em] uppercase text-[#4A0E1B]">Signature Creations</p>
                  <h2 className="font-display text-4xl font-semibold text-[#231410]">Featured Royal Pieces</h2>
                </div>
                <button
                  type="button"
                  onClick={() => navigateToShop('all')}
                  className="rounded border border-[#C89B3C]/60 px-5 py-2 text-xs font-semibold text-[#4A0E1B] hover:bg-white"
                >
                  Open Full Catalog
                </button>
              </div>
              <div className="grid gap-6 sm:grid-cols-2 lg:grid-cols-4">
                {products.filter((p) => p.isActive && p.isFeatured).slice(0, 4).map((product) => (
                  <ProductCard
                    key={product.id}
                    product={product}
                    inWishlist={activeWishlistIds.includes(product.id)}
                    onToggleWishlist={handleToggleWishlist}
                    onAddToBag={(p) => handleAddToBag(p, 1, false)}
                    onOpenDetail={setSelectedProduct}
                  />
                ))}
              </div>
            </div>
          </section>

          {/* Brand Story & Testimonials */}
          <section className="py-16">
            <div className="mx-auto max-w-[min(92vw,1680px)] px-6">
              <div className="grid items-center gap-12 lg:grid-cols-2">
                <div>
                  <p className="text-xs tracking-[0.14em] uppercase text-[#4A0E1B]">RATNAMAHAL · ROYAL JEWELLERY HOUSE</p>
                  <h2 className="font-display mt-1 text-4xl font-semibold text-[#231410]">
                    The Art of Timeless Elegance.
                  </h2>
                  <p className="mt-4 text-base leading-relaxed text-[#4A3E39]">
                    RATNAMAHAL currently operates as an online jewellery store—presenting genuine gold jewellery designs on a made-to-order basis alongside a curated online collection of imitation jewellery for everyday styling, celebrations, and special occasions.
                  </p>
                </div>
                <div className="grid gap-4">
                  {TESTIMONIALS.map((t) => (
                    <blockquote key={t.name} className="rounded-lg border border-[#231410]/10 bg-white p-5">
                      <p className="text-sm text-[#2D221E]">&ldquo;{t.quote}&rdquo;</p>
                      <footer className="mt-2 text-xs text-[#665852]">
                        <strong className="text-[#4A0E1B]">{t.name}</strong> · {t.city} · {t.occasion}
                      </footer>
                    </blockquote>
                  ))}
                </div>
              </div>

              <div className="mt-14 flex flex-wrap items-center justify-between gap-6 rounded-xl border border-[#C89B3C]/35 bg-[#231410] p-8 text-[#FFFDF9]">
                <div>
                  <div className="text-xs tracking-wider uppercase text-[#E2C078]">RATNAMAHAL · Online Lookbooks</div>
                  <h3 className="font-display mt-1 text-3xl font-semibold">Receive Seasonal &amp; Bridal Design Updates</h3>
                </div>
                {newsletterSaved ? (
                  <p className="text-sm text-[#E2C078]">Thank you for subscribing to our bridal &amp; festive lookbook.</p>
                ) : (
                  <form
                    onSubmit={(e) => {
                      e.preventDefault();
                      if (newsletterEmail.trim()) setNewsletterSaved(true);
                    }}
                    className="flex w-full max-w-md flex-wrap gap-2.5"
                  >
                    <input
                      type="email"
                      required
                      value={newsletterEmail}
                      onChange={(e) => setNewsletterEmail(e.target.value)}
                      placeholder="Enter your email address"
                      className="min-w-[200px] flex-1 rounded bg-white px-4 py-2.5 text-sm text-[#1F1613]"
                    />
                    <button type="submit" className="rounded bg-[#D5AA4D] px-5 py-2.5 text-sm font-semibold text-[#1A0F0A]">
                      Subscribe
                    </button>
                  </form>
                )}
              </div>
            </div>
          </section>
        </>
      )}

      {view === 'shop' && (
        <section className="py-12">
          <div className="mx-auto max-w-[min(92vw,1680px)] px-6">
            <div className="mb-6 flex flex-wrap items-end justify-between gap-4">
              <div>
                <p className="text-xs tracking-[0.12em] uppercase text-[#4A0E1B]">
                  {deptFilter === 'original_gold' ? 'Made to Order · Price on Request · Contact for Customization' : deptFilter === 'imitation_gold' ? 'Online Jewellery Collection · Shop Online' : 'RATNAMAHAL · Online Jewellery Collection'}
                </p>
                <h1 className="font-display text-4xl font-semibold text-[#231410]">
                  {deptFilter === 'original_gold' ? 'RATNAMAHAL – REAL GOLD JEWELLERY' : deptFilter === 'imitation_gold' ? 'RATNAMAHAL – IMITATION JEWELLERY' : 'Online Jewellery Collection'}
                </h1>
              </div>
              <div className="font-mono-tabular text-xs text-[#665852]">{filteredProducts.length} pieces available</div>
            </div>

            <div className="mb-8 grid gap-3 rounded-xl border border-[#231410]/10 bg-white p-4 sm:grid-cols-2 lg:grid-cols-5">
              <div className="relative">
                <Search className="absolute top-2.5 left-3 h-4 w-4 text-[#665852]" />
                <input
                  type="text"
                  value={searchQuery}
                  onChange={(e) => setSearchQuery(e.target.value)}
                  placeholder="Search SKU or name..."
                  className="w-full rounded border border-[#231410]/20 py-2 pr-3 pl-9 text-sm"
                />
              </div>
              <select
                value={deptFilter}
                onChange={(e) => setDeptFilter(e.target.value as 'all' | Department)}
                className="rounded border border-[#231410]/20 px-3 py-2 text-sm"
              >
                <option value="all">Both Departments</option>
                <option value="original_gold">Original Gold</option>
                <option value="imitation_gold">Imitation Gold</option>
              </select>
              <select
                value={categoryFilter}
                onChange={(e) => setCategoryFilter(e.target.value)}
                className="rounded border border-[#231410]/20 px-3 py-2 text-sm"
              >
                <option value="all">All Categories</option>
                {CATEGORIES.map((c) => (
                  <option key={c.id} value={c.name}>{c.name}</option>
                ))}
              </select>
              <select
                value={purityFilter}
                onChange={(e) => setPurityFilter(e.target.value as 'all' | GoldPurity)}
                className="rounded border border-[#231410]/20 px-3 py-2 text-sm"
              >
                <option value="all">Any Purity</option>
                <option value="24K">24K Gold</option>
                <option value="22K">22K Gold</option>
                <option value="20K">20K Gold</option>
                <option value="18K">18K Gold</option>
              </select>
              <select
                value={sortBy}
                onChange={(e) => setSortBy(e.target.value as typeof sortBy)}
                className="rounded border border-[#231410]/20 px-3 py-2 text-sm"
              >
                <option value="newest">Newest Arrivals</option>
                <option value="popular">Bestsellers</option>
                {deptFilter !== 'original_gold' && (
                  <>
                    <option value="price_asc">Imitation Price: Low to High</option>
                    <option value="price_desc">Imitation Price: High to Low</option>
                  </>
                )}
              </select>
            </div>

            {filteredProducts.length === 0 ? (
              <div className="rounded-xl border border-[#231410]/10 bg-white p-12 text-center">
                <p className="text-sm text-[#665852]">No jewellery matched your active filters.</p>
                <button
                  type="button"
                  onClick={() => {
                    setDeptFilter('all');
                    setCategoryFilter('all');
                    setPurityFilter('all');
                    setSearchQuery('');
                  }}
                  className="mt-4 rounded bg-[#4A0E1B] px-5 py-2 text-xs font-semibold text-white"
                >
                  Reset Filters
                </button>
              </div>
            ) : (
              <div className="grid gap-6 sm:grid-cols-2 lg:grid-cols-4">
                {filteredProducts.map((product) => (
                  <ProductCard
                    key={product.id}
                    product={product}
                    inWishlist={activeWishlistIds.includes(product.id)}
                    onToggleWishlist={handleToggleWishlist}
                    onAddToBag={(p) => handleAddToBag(p, 1, false)}
                    onOpenDetail={setSelectedProduct}
                  />
                ))}
              </div>
            )}
          </div>
        </section>
      )}

      {view === 'cart' && (
        <CartCheckoutView
          cart={cart}
          coupons={coupons}
          onUpdateQty={(pid, qty) =>
            setCart((prev) => prev.map((c) => (c.product.id === pid ? { ...c, quantity: qty } : c)))
          }
          onRemoveItem={(pid) => setCart((prev) => prev.filter((c) => c.product.id !== pid))}
          onPlaceOrder={handlePlaceOrder}
          onBackToShop={() => setView('shop')}
        />
      )}

      {view === 'account' && (
        <CustomerPortal
          wishlistIds={wishlistIds}
          orders={orders}
          products={products}
          initialTab={accountTab}
          currentCustomer={currentCustomer}
          accounts={accounts}
          onLogin={(acc) => setCurrentCustomerId(acc.id)}
          onRegister={(acc) => {
            setAccounts((prev) => [...prev, acc]);
            setCurrentCustomerId(acc.id);
          }}
          onUpdateAccount={(updated) =>
            setAccounts((prev) => prev.map((a) => (a.id === updated.id ? updated : a)))
          }
          onLogout={() => setCurrentCustomerId(null)}
          onAddToBag={(p) => handleAddToBag(p, 1, false)}
          onToggleWishlist={handleToggleWishlist}
          onOpenProduct={setSelectedProduct}
          onBackToShop={() => setView('shop')}
        />
      )}

      {selectedProduct && (
        <ProductDetailModal
          product={selectedProduct}
          reviews={reviews}
          relatedProducts={products.filter((p) => p.id !== selectedProduct.id && p.category === selectedProduct.category)}
          inWishlist={activeWishlistIds.includes(selectedProduct.id)}
          defaultCustomerName={currentCustomer?.fullName ?? ''}
          defaultCustomerPhone={currentCustomer?.phone ?? ''}
          defaultCustomerEmail={currentCustomer?.email ?? ''}
          onClose={() => setSelectedProduct(null)}
          onAddToBag={handleAddToBag}
          onToggleWishlist={handleToggleWishlist}
          onSubmitReview={handleSubmitReview}
          onSubmitEnquiry={handleSubmitEnquiry}
          onSelectProduct={setSelectedProduct}
        />
      )}

      <footer className="border-t-2 border-[#C89B3C] bg-[#231410] py-14 text-[#FFFDF9]/80">
        <div className="mx-auto grid max-w-[min(92vw,1680px)] gap-10 px-6 sm:grid-cols-2 lg:grid-cols-4">
          <div>
            <div className="font-display text-2xl font-bold tracking-[0.1em] text-[#E2C078]">RATNAMAHAL</div>
            <div className="text-[10px] font-semibold tracking-[0.22em] uppercase text-[#E2C078]/80">ROYAL JEWELLERY HOUSE</div>
            <p className="font-display mt-2 text-base italic text-[#E2C078]">The Art of Timeless Elegance.</p>
            <p className="mt-2 text-xs text-[#FFFDF9]/75">
              RATNAMAHAL currently operates as an online jewellery store.
            </p>
          </div>
          <div>
            <h4 className="font-display mb-3 text-base font-semibold text-[#E2C078]">RATNAMAHAL – REAL GOLD JEWELLERY</h4>
            <div className="space-y-1.5 text-xs text-[#FFFDF9]/80">
              <div>Made to Order · Price on Request</div>
              <div>Phone: <span className="font-mono-tabular font-semibold text-[#FFFDF9]">9737988789</span></div>
              <div className="text-[#FFFDF9]/70">Business Location: Vaghanpole, Ratanpole, Ahmedabad, Gujarat, India</div>
              <div className="pt-1">
                <a href="https://wa.me/919737988789?text=Hello%20RATNAMAHAL%20%E2%80%93%20REAL%20GOLD%20JEWELLERY%2C%20I%20would%20like%20to%20enquire%20about%20a%20made-to-order%20gold%20design." target="_blank" rel="noopener noreferrer" className="font-semibold text-[#E2C078] hover:underline">
                  WhatsApp Real Gold Team &rarr;
                </a>
              </div>
            </div>
          </div>
          <div>
            <h4 className="font-display mb-3 text-base font-semibold text-[#E2C078]">RATNAMAHAL – IMITATION JEWELLERY</h4>
            <div className="space-y-2 text-xs text-[#FFFDF9]/80">
              <div>Online Imitation Jewellery Collection</div>
              <div>
                <strong className="text-[#FFFDF9]">Devendra Patadiya:</strong> <span className="font-mono-tabular">9106187776</span>{' '}
                · <a href="https://wa.me/919106187776?text=Hello%20Devendra%20Patadiya%2C%20I%20would%20like%20to%20enquire%20about%20RATNAMAHAL%20%E2%80%93%20IMITATION%20JEWELLERY." target="_blank" rel="noopener noreferrer" className="text-[#E2C078] hover:underline">WhatsApp</a>
              </div>
              <div>
                <strong className="text-[#FFFDF9]">Devashish Modi:</strong> <span className="font-mono-tabular">9265643180</span>{' '}
                · <a href="https://wa.me/919265643180?text=Hello%20Devashish%20Modi%2C%20I%20would%20like%20to%20enquire%20about%20RATNAMAHAL%20%E2%80%93%20IMITATION%20JEWELLERY." target="_blank" rel="noopener noreferrer" className="text-[#E2C078] hover:underline">WhatsApp</a>
              </div>
            </div>
          </div>
          <div>
            <h4 className="font-display mb-3 text-base font-semibold text-[#E2C078]">Online Store</h4>
            <div className="grid gap-2 text-xs">
              <button type="button" onClick={() => navigateToShop('original_gold')} className="text-left hover:text-[#E2C078]">Real Gold Designs</button>
              <button type="button" onClick={() => navigateToShop('imitation_gold')} className="text-left hover:text-[#E2C078]">Imitation Collection</button>
              <button type="button" onClick={() => setView('cart')} className="text-left hover:text-[#E2C078]">Shopping Bag</button>
              <button type="button" onClick={() => openPortal(currentCustomer ? 'overview' : 'signin')} className="text-left hover:text-[#E2C078]">
                {currentCustomer ? 'My Account' : 'Sign In'}
              </button>
            </div>
          </div>
        </div>
      </footer>
    </div>
  );
}
