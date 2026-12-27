import React, { useEffect, useMemo, useState } from 'react';
import {
  CAMPAIGN_IMAGES,
  CATEGORIES,
  CouponItem,
  Department,
  DesignEnquiry,
  EnquiryStatus,
  formatINR,
  GoldPurity,
  GoldRate,
  JewelleryProduct,
  OrderRecord,
} from '../data/jewelleryData';
import { fetchLiveGoldRatesInr, GoldRateMode } from '../utils/liveGoldRates';
import { CustomerAccount } from './CustomerPortal';
import {
  ArrowLeft,
  Coins,
  Film,
  FolderUp,
  Image as ImageIcon,
  LayoutDashboard,
  Link2,
  LogOut,
  MessageSquareQuote,
  Package,
  Plus,
  Settings,
  ShoppingBag,
  Sparkles,
  Tag,
  Trash2,
  Upload,
  Users,
  X,
} from 'lucide-react';

interface AdminAccount {
  fullName: string;
  email: string;
  username: string;
  password: string;
  role: 'super_admin';
}

interface Props {
  initialSetupRoute?: boolean;
  products: JewelleryProduct[];
  onUpdateProducts: (next: JewelleryProduct[]) => void;
  goldRates: GoldRate[];
  onUpdateGoldRates: (next: GoldRate[]) => void;
  goldRateMode?: GoldRateMode;
  onChangeGoldRateMode?: (mode: GoldRateMode) => void;
  goldPremiumPct?: number;
  onChangeGoldPremiumPct?: (pct: number) => void;
  orders: OrderRecord[];
  onUpdateOrders: (next: OrderRecord[]) => void;
  coupons: CouponItem[];
  onUpdateCoupons: (next: CouponItem[]) => void;
  enquiries: DesignEnquiry[];
  onUpdateEnquiries: (next: DesignEnquiry[]) => void;
  customers: CustomerAccount[];
  onBackToStorefront: () => void;
}

type AdminSection =
  | 'overview'
  | 'products'
  | 'bulk_studio'
  | 'enquiries'
  | 'orders'
  | 'gold_rates'
  | 'coupons'
  | 'customers'
  | 'site_settings';

interface StagedDesignItem {
  id: number;
  filename: string;
  dataUrl: string;
  signature: string;
  isDuplicate: boolean;
  productName: string;
  sku: string;
  category: string;
  productType: 'unassigned' | Department;
  collection: JewelleryProduct['collection'];
  designStyle: string;
  shortDescription: string;
  fullDescription: string;
  keywords: string;
  imageAltText: string;
  returnPolicy: string;
  // Real Gold (Made to Order) specs
  purity: '' | GoldPurity;
  weightNotes: string;
  grossWeightGrams: string;
  netGoldWeightGrams: string;
  stoneWeightGrams: string;
  makingCharges: string;
  hallmarkHuid: string;
  certificationInfo: string;
  // Imitation Gold specs & pricing/inventory
  imitationPrice: string;
  imitationComparePrice: string;
  gstPercent: string;
  imitationStock: string;
  imitationAvailability: 'in_stock' | 'out_of_stock' | 'made_to_order';
  imitationMaterial: string;
  platingType: string;
  colour: string;
  sizeInfo: string;
  imitationWeightGrams: string;
  stoneDetails: string;
  careInstructions: string;
  aiStatus: 'waiting_ai' | 'needs_review' | 'approved';
  status: 'awaiting_review' | 'draft_saved' | 'published' | 'skipped_duplicate';
}

export const AdminPortal: React.FC<Props> = ({
  initialSetupRoute = false,
  products,
  onUpdateProducts,
  goldRates,
  onUpdateGoldRates,
  goldRateMode = 'live_online',
  onChangeGoldRateMode,
  goldPremiumPct = 0,
  onChangeGoldPremiumPct,
  orders,
  onUpdateOrders,
  coupons,
  onUpdateCoupons,
  enquiries,
  onUpdateEnquiries,
  customers,
  onBackToStorefront,
}) => {
  const [adminAccount, setAdminAccount] = useState<AdminAccount | null>(() => {
    try {
      const saved = sessionStorage.getItem('ratnamahal_admin_account');
      return saved ? (JSON.parse(saved) as AdminAccount) : null;
    } catch {
      return null;
    }
  });
  const [isAdminSignedIn, setIsAdminSignedIn] = useState<boolean>(() => {
    try {
      return sessionStorage.getItem('ratnamahal_admin_session') === '1';
    } catch {
      return false;
    }
  });
  const [showSetupLocked, setShowSetupLocked] = useState<boolean>(initialSetupRoute && adminAccount !== null);

  // Initial Setup form
  const [setupName, setSetupName] = useState('');
  const [setupEmail, setSetupEmail] = useState('');
  const [setupUsername, setSetupUsername] = useState('');
  const [setupPassword, setSetupPassword] = useState('');
  const [setupConfirm, setSetupConfirm] = useState('');
  const [setupError, setSetupError] = useState('');

  // Login form
  const [identifier, setIdentifier] = useState('');
  const [loginPassword, setLoginPassword] = useState('');
  const [loginError, setLoginError] = useState('');
  const [loginFlash, setLoginFlash] = useState('');

  // Console state
  const [section, setSection] = useState<AdminSection>('overview');
  const [rateDrafts, setRateDrafts] = useState<Record<string, string>>(() => {
    const map: Record<string, string> = {};
    goldRates.forEach((r) => {
      map[r.purity] = String(r.ratePerGram);
    });
    return map;
  });
  const [premiumDraft, setPremiumDraft] = useState<string>(String(goldPremiumPct));
  const [rateMessage, setRateMessage] = useState('');
  const [isFetchingLiveRate, setIsFetchingLiveRate] = useState(false);

  useEffect(() => {
    setPremiumDraft(String(goldPremiumPct));
  }, [goldPremiumPct]);

  useEffect(() => {
    if (goldRateMode === 'live_online') {
      const map: Record<string, string> = {};
      goldRates.forEach((r) => {
        map[r.purity] = String(r.ratePerGram);
      });
      setRateDrafts(map);
    }
  }, [goldRates, goldRateMode]);

  // Quick Add Product form
  const [newProdName, setNewProdName] = useState('');
  const [newProdSku, setNewProdSku] = useState('');
  const [newProdDept, setNewProdDept] = useState<Department>('original_gold');
  const [newProdCat, setNewProdCat] = useState<string>(CATEGORIES[0].name);
  const [newProdPurity, setNewProdPurity] = useState<GoldPurity>('22K');
  const [newProdPrice, setNewProdPrice] = useState('');
  const [newProdStock, setNewProdStock] = useState('5');
  const [newProdImages, setNewProdImages] = useState<string[]>([]);
  const [newProdVideos, setNewProdVideos] = useState<string[]>([]);
  const [newMediaUrl, setNewMediaUrl] = useState('');
  const [newMediaType, setNewMediaType] = useState<'image' | 'video'>('image');
  const [newMediaError, setNewMediaError] = useState('');

  // Existing product media editor
  const [editingMediaProductId, setEditingMediaProductId] = useState<number | null>(null);
  const [editMediaUrl, setEditMediaUrl] = useState('');
  const [editMediaType, setEditMediaType] = useState<'image' | 'video'>('image');
  const [editMediaError, setEditMediaError] = useState('');

  // Bulk Design Studio preview staging state
  const [stagedItems, setStagedItems] = useState<StagedDesignItem[]>([]);
  const [selectedStagedIds, setSelectedStagedIds] = useState<number[]>([]);
  const [bulkCatVal, setBulkCatVal] = useState<string>(CATEGORIES[0].name);
  const [bulkTypeVal, setBulkTypeVal] = useState<Department>('original_gold');
  const [bulkNotice, setBulkNotice] = useState('');

  const [settingsSavedNotice, setSettingsSavedNotice] = useState('');

  const kpis = useMemo(() => {
    const totalRevenue = orders
      .filter((o) => o.orderStatus !== 'cancelled' && o.orderStatus !== 'returned')
      .reduce((sum, o) => sum + o.total, 0);
    const pendingPayments = orders.filter((o) => o.paymentStatus === 'verification_pending').length;
    const activeCount = products.filter((p) => p.isActive).length;
    return { totalRevenue, pendingPayments, activeCount, totalOrders: orders.length };
  }, [orders, products]);

  const handleInitialSetupSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    setSetupError('');

    const emailNorm = setupEmail.trim().toLowerCase();
    const userNorm = setupUsername.trim();
    const hasUpper = /[A-Z]/.test(setupPassword);
    const hasLower = /[a-z]/.test(setupPassword);
    const hasDigit = /[0-9]/.test(setupPassword);

    if (!setupName.trim() || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(emailNorm) || !/^[A-Za-z0-9_.-]{3,50}$/.test(userNorm)) {
      setSetupError('Enter a valid full name, email address, and username (3–50 letters, numbers, dots, or underscores).');
      return;
    }
    if (setupPassword.length < 10 || !hasUpper || !hasLower || !hasDigit) {
      setSetupError('Password must be at least 10 characters and include uppercase, lowercase, and numeric characters.');
      return;
    }
    if (setupPassword !== setupConfirm) {
      setSetupError('Password and confirmation password do not match.');
      return;
    }

    const created: AdminAccount = {
      fullName: setupName.trim(),
      email: emailNorm,
      username: userNorm,
      password: setupPassword,
      role: 'super_admin',
    };
    try {
      sessionStorage.setItem('ratnamahal_admin_account', JSON.stringify(created));
    } catch {
      // Ignore storage failure
    }
    setAdminAccount(created);
    setSetupPassword('');
    setSetupConfirm('');
    setShowSetupLocked(false);
    setLoginFlash('Super Admin initialized securely. Please sign in below.');
  };

  const handleAdminSignIn = (e: React.FormEvent) => {
    e.preventDefault();
    setLoginError('');
    setLoginFlash('');

    if (!adminAccount) return;
    const idNorm = identifier.trim().toLowerCase();
    const matchesUser =
      adminAccount.email.toLowerCase() === idNorm || adminAccount.username.toLowerCase() === idNorm;
    if (!matchesUser || loginPassword !== adminAccount.password) {
      setLoginError('Invalid administrator credentials.');
      return;
    }

    try {
      sessionStorage.setItem('ratnamahal_admin_session', '1');
    } catch {
      // Ignore storage failure
    }
    setLoginPassword('');
    setIsAdminSignedIn(true);
  };

  const handleAdminSignOut = () => {
    try {
      sessionStorage.removeItem('ratnamahal_admin_session');
    } catch {
      // Ignore storage failure
    }
    setIsAdminSignedIn(false);
    setLoginFlash('Signed out of the administrator console.');
  };

  // 1. Setup Locked screen if setup-admin is visited after completion
  if (showSetupLocked && adminAccount) {
    return (
      <div className="flex min-h-screen items-center justify-center bg-[#231210] px-6 py-12">
        <div className="w-full max-w-[460px] rounded-xl border border-[#C89B3C] bg-[#FFFDF9] p-8 text-center shadow-2xl">
          <div className="font-display text-2xl font-bold text-[#4A0E1B]">RatnaMahal</div>
          <h1 className="font-display mt-3 text-3xl font-semibold text-[#231410]">Initial Setup Completed</h1>
          <p className="mt-2 text-sm text-[#4A3E39]">
            An administrator account has already been initialized for this store. Please sign in at the administrator console.
          </p>
          <button
            type="button"
            onClick={() => setShowSetupLocked(false)}
            className="mt-6 rounded bg-[#4A0E1B] px-5 py-2.5 text-xs font-semibold text-white hover:bg-[#320811]"
          >
            Go to Admin Sign In
          </button>
        </div>
      </div>
    );
  }

  // 2. Initial Super Admin Setup (only while zero admins exist)
  if (!adminAccount) {
    return (
      <div className="flex min-h-screen items-center justify-center bg-[#231210] px-6 py-12">
        <div className="w-full max-w-[440px] rounded-xl border border-[#C89B3C] bg-white p-8 shadow-2xl">
          <h1 className="font-display text-3xl font-semibold text-[#4A0E1B]">Initial Admin Setup</h1>
          <p className="mt-1 mb-5 text-xs text-[#6C5D57]">
            Create your private Super Admin account. This installer locks automatically after completion.
          </p>
          {setupError && (
            <div className="mb-4 rounded-md bg-red-50 p-3 text-xs text-red-800">{setupError}</div>
          )}
          <form onSubmit={handleInitialSetupSubmit} className="grid gap-3">
            <input
              type="text"
              required
              value={setupName}
              onChange={(e) => setSetupName(e.target.value)}
              placeholder="Full Name"
              className="rounded-md border border-[#ccc] px-3 py-2.5 text-sm"
            />
            <input
              type="email"
              required
              value={setupEmail}
              onChange={(e) => setSetupEmail(e.target.value)}
              placeholder="Admin Email"
              className="rounded-md border border-[#ccc] px-3 py-2.5 text-sm"
            />
            <input
              type="text"
              required
              pattern="[A-Za-z0-9_.-]{3,50}"
              value={setupUsername}
              onChange={(e) => setSetupUsername(e.target.value)}
              placeholder="Admin Username (3+ chars)"
              className="rounded-md border border-[#ccc] px-3 py-2.5 text-sm"
            />
            <input
              type="password"
              required
              minLength={10}
              value={setupPassword}
              onChange={(e) => setSetupPassword(e.target.value)}
              placeholder="Password (10+ chars, upper, lower & number)"
              className="rounded-md border border-[#ccc] px-3 py-2.5 text-sm"
            />
            <input
              type="password"
              required
              minLength={10}
              value={setupConfirm}
              onChange={(e) => setSetupConfirm(e.target.value)}
              placeholder="Confirm Password"
              className="rounded-md border border-[#ccc] px-3 py-2.5 text-sm"
            />
            <button
              type="submit"
              className="mt-1 rounded-md bg-[#4A0E1B] py-3 text-sm font-semibold text-white hover:bg-[#320811]"
            >
              Create Super Admin
            </button>
          </form>
          <p className="mt-5 text-center text-xs">
            <button type="button" onClick={onBackToStorefront} className="text-[#4A0E1B] hover:underline">
              Return to Storefront
            </button>
          </p>
        </div>
      </div>
    );
  }

  // 3. Protected Admin Sign In Page
  if (!isAdminSignedIn) {
    return (
      <div className="flex min-h-screen items-center justify-center bg-[#231210] px-6 py-12">
        <div className="w-full max-w-[420px] rounded-xl border border-[#C89B3C] bg-white p-8 shadow-2xl">
          <h1 className="font-display text-3xl font-semibold text-[#4A0E1B]">RatnaMahal Atelier</h1>
          <p className="mt-1 mb-5 text-xs text-[#6C5D57]">Protected Showroom Administration</p>
          {loginFlash && (
            <div className="mb-4 rounded-md bg-emerald-50 p-3 text-xs text-emerald-900">{loginFlash}</div>
          )}
          {loginError && (
            <div className="mb-4 rounded-md bg-red-50 p-3 text-xs text-red-800">{loginError}</div>
          )}
          <form onSubmit={handleAdminSignIn} className="grid gap-3.5">
            <input
              type="text"
              required
              value={identifier}
              onChange={(e) => setIdentifier(e.target.value)}
              placeholder="Admin Email or Username"
              className="rounded-md border border-[#ccc] px-3 py-2.5 text-sm"
            />
            <input
              type="password"
              required
              value={loginPassword}
              onChange={(e) => setLoginPassword(e.target.value)}
              placeholder="Password"
              className="rounded-md border border-[#ccc] px-3 py-2.5 text-sm"
            />
            <button
              type="submit"
              className="rounded-md bg-[#4A0E1B] py-3 text-sm font-semibold text-white hover:bg-[#320811]"
            >
              Sign In to Console
            </button>
          </form>
          <p className="mt-5 text-center text-xs">
            <button type="button" onClick={onBackToStorefront} className="text-[#4A0E1B] hover:underline">
              Return to Storefront
            </button>
          </p>
        </div>
      </div>
    );
  }

  // 4. Authenticated Admin Dashboard
  const readImageAsDataUrl = (file: File): Promise<string> =>
    new Promise((resolve, reject) => {
      const reader = new FileReader();
      reader.onload = () => resolve(String(reader.result || ''));
      reader.onerror = () => reject(new Error('Could not read image file.'));
      reader.readAsDataURL(file);
    });

  const handleQueuedFiles = async (
    files: FileList | null,
    target: 'new' | 'edit',
    productId?: number
  ) => {
    if (!files || files.length === 0) return;
    const setErr = target === 'new' ? setNewMediaError : setEditMediaError;
    setErr('');

    const addedImages: string[] = [];
    const addedVideos: string[] = [];

    for (const file of Array.from(files)) {
      const lower = file.name.toLowerCase();
      const isImage =
        file.type.startsWith('image/') ||
        lower.endsWith('.jpg') ||
        lower.endsWith('.jpeg') ||
        lower.endsWith('.png') ||
        lower.endsWith('.webp');
      const isVideo =
        file.type.startsWith('video/') ||
        lower.endsWith('.mp4') ||
        lower.endsWith('.webm') ||
        lower.endsWith('.mov');

      if (isImage) {
        if (file.size > 5 * 1024 * 1024) {
          setErr(`"${file.name}" exceeds the 5 MB image limit.`);
          continue;
        }
        try {
          const dataUrl = await readImageAsDataUrl(file);
          if (dataUrl) addedImages.push(dataUrl);
        } catch {
          setErr(`Could not process image "${file.name}".`);
        }
      } else if (isVideo) {
        if (file.size > 50 * 1024 * 1024) {
          setErr(`"${file.name}" exceeds the 50 MB video limit.`);
          continue;
        }
        addedVideos.push(URL.createObjectURL(file));
      } else {
        setErr(`Unsupported format "${file.name}". Use JPG, PNG, WebP, MP4, WebM, or MOV.`);
      }
    }

    if (target === 'new') {
      if (addedImages.length > 0) setNewProdImages((prev) => [...prev, ...addedImages]);
      if (addedVideos.length > 0) setNewProdVideos((prev) => [...prev, ...addedVideos]);
    } else if (productId !== undefined && (addedImages.length > 0 || addedVideos.length > 0)) {
      onUpdateProducts(
        products.map((item) =>
          item.id === productId
            ? {
                ...item,
                images: [...item.images, ...addedImages],
                videos: [...(item.videos ?? []), ...addedVideos],
              }
            : item
        )
      );
    }
  };

  const handleAddQueuedUrl = (target: 'new' | 'edit', productId?: number) => {
    const raw = (target === 'new' ? newMediaUrl : editMediaUrl).trim();
    const kind = target === 'new' ? newMediaType : editMediaType;
    const setErr = target === 'new' ? setNewMediaError : setEditMediaError;
    setErr('');

    if (!raw || !/^https?:\/\/\S+$/i.test(raw)) {
      setErr('Enter a valid http:// or https:// media URL.');
      return;
    }

    if (target === 'new') {
      if (kind === 'video') {
        setNewProdVideos((prev) => [...prev, raw]);
      } else {
        setNewProdImages((prev) => [...prev, raw]);
      }
      setNewMediaUrl('');
    } else if (productId !== undefined) {
      onUpdateProducts(
        products.map((item) =>
          item.id === productId
            ? {
                ...item,
                images: kind === 'image' ? [...item.images, raw] : item.images,
                videos: kind === 'video' ? [...(item.videos ?? []), raw] : item.videos,
              }
            : item
        )
      );
      setEditMediaUrl('');
    }
  };

  const handleAddProduct = (e: React.FormEvent) => {
    e.preventDefault();
    const isOrig = newProdDept === 'original_gold';
    const priceNum = isOrig ? 0 : Number(newProdPrice);
    const stockNum = isOrig ? 0 : Math.max(0, Number(newProdStock) || 0);
    if (!newProdName.trim() || !newProdSku.trim()) return;
    if (!isOrig && (!Number.isFinite(priceNum) || priceNum <= 0)) return;

    const fallbackImg = isOrig ? CAMPAIGN_IMAGES.necklace : CAMPAIGN_IMAGES.imitationSet;
    const finalImages = newProdImages.length > 0 ? newProdImages : [fallbackImg];

    const item: JewelleryProduct = {
      id: Date.now(),
      category: newProdCat,
      department: newProdDept,
      name: newProdName.trim(),
      sku: newProdSku.trim().toUpperCase(),
      shortDescription: isOrig ? 'Made-to-Order Original Gold Design' : '24K Finish Imitation Creation',
      description: `${newProdName.trim()} crafted in our Jaipur heritage atelier.`,
      collection: 'royal',
      price: isOrig ? 0 : Math.round(priceNum),
      stockQty: stockNum,
      isFeatured: true,
      isBestseller: false,
      isNewArrival: true,
      isActive: true,
      images: finalImages,
      videos: newProdVideos.length > 0 ? newProdVideos : undefined,
      goldPurity: isOrig ? newProdPurity : undefined,
      gstPercent: 3,
      imitationMaterial: !isOrig ? 'High-Grade Copper Alloy' : undefined,
      platingType: !isOrig ? '24K Micro Gold Polish' : undefined,
      returnPolicy: isOrig ? 'Made to order with insured delivery upon approval.' : '15-Day Insured Exchange',
    };
    onUpdateProducts([item, ...products]);
    setNewProdName('');
    setNewProdSku('');
    setNewProdPrice('');
    setNewProdImages([]);
    setNewProdVideos([]);
    setNewMediaUrl('');
    setNewMediaError('');
  };

  const isCategoryCompat = (catName: string, prodType: 'unassigned' | Department): boolean => {
    if (prodType === 'unassigned') return true;
    const cat = CATEGORIES.find((c) => c.name === catName);
    if (!cat) return true;
    return cat.department === 'both' || cat.department === prodType;
  };

  const handleBulkFilesUpload = async (files: FileList | null) => {
    if (!files || files.length === 0) return;
    const next: StagedDesignItem[] = [];
    const existingSigs = new Set(stagedItems.map((s) => s.signature));

    for (const file of Array.from(files)) {
      if (!file.type.startsWith('image/')) continue;
      const dataUrl = await readImageAsDataUrl(file);
      const sig = `${file.size}:${dataUrl.slice(0, 120)}:${dataUrl.slice(-80)}`;
      const isDup = existingSigs.has(sig);
      existingSigs.add(sig);
      const rawBase = file.name.replace(/\.[^/.]+$/, '').replace(/[_-]+/g, ' ').trim();
      const looksRaw =
        !rawBase ||
        /^(fb\s*img|img|dsc|pxl|wa|whatsapp|screenshot|photo|image|vid|dcim)\b/i.test(rawBase) ||
        /^[0-9\s]+$/.test(rawBase) ||
        /\d{6,}/.test(rawBase);
      next.push({
        id: Date.now() + Math.floor(Math.random() * 100000),
        filename: file.name,
        dataUrl,
        signature: sig,
        isDuplicate: isDup,
        productName: looksRaw ? 'Untitled Jewellery Design' : rawBase.replace(/\b\w/g, (m) => m.toUpperCase()),
        sku: '',
        category: '',
        productType: 'unassigned',
        collection: 'royal',
        designStyle: '',
        shortDescription: '',
        fullDescription: '',
        keywords: '',
        imageAltText: '',
        returnPolicy: '',
        purity: '',
        weightNotes: '',
        grossWeightGrams: '',
        netGoldWeightGrams: '',
        stoneWeightGrams: '',
        makingCharges: '',
        hallmarkHuid: '',
        certificationInfo: '',
        imitationPrice: '',
        imitationComparePrice: '',
        gstPercent: '3',
        imitationStock: '10',
        imitationAvailability: 'in_stock',
        imitationMaterial: '',
        platingType: '',
        colour: '',
        sizeInfo: '',
        imitationWeightGrams: '',
        stoneDetails: '',
        careInstructions: '',
        aiStatus: 'waiting_ai',
        status: 'awaiting_review',
      });
    }
    setStagedItems((prev) => [...next, ...prev]);
    setBulkNotice(
      `Staged ${next.length} design image(s). On your deployed PHP/MySQL site, server-side Vision AI automatically analyses each photo immediately after staging. In this local preview, edit any card below or test dynamic Real Gold vs Imitation Gold fields.`
    );
  };

  const handleBulkImport = (mode: 'draft' | 'publish') => {
    const targets = stagedItems.filter((it) => selectedStagedIds.includes(it.id) && it.status === 'awaiting_review');
    if (targets.length === 0) {
      setBulkNotice('Select at least one pending design first.');
      return;
    }
    const createdProducts: JewelleryProduct[] = [];
    let skipped = 0;
    let failed = 0;

    const updatedStage = stagedItems.map((it) => {
      if (!selectedStagedIds.includes(it.id) || it.status !== 'awaiting_review') return it;
      if (it.isDuplicate) {
        skipped++;
        return { ...it, status: 'skipped_duplicate' as const };
      }
      if (it.productType === 'unassigned') {
        failed++;
        return it;
      }
      if (it.category && !isCategoryCompat(it.category, it.productType)) {
        failed++;
        return it;
      }
      const isOrig = it.productType === 'original_gold';
      const imitPrice = Number(it.imitationPrice);
      const imitCompare = Number(it.imitationComparePrice);
      if (!isOrig && mode === 'publish' && (!Number.isFinite(imitPrice) || imitPrice <= 0)) {
        failed++;
        return it;
      }
      if (!isOrig && it.imitationComparePrice.trim() !== '' && Number.isFinite(imitCompare) && imitPrice > 0 && imitCompare < imitPrice) {
        failed++;
        return it;
      }
      const fallbackCat = CATEGORIES.find((c) => c.department === it.productType || c.department === 'both')?.name || CATEGORIES[0].name;
      createdProducts.push({
        id: Date.now() + Math.floor(Math.random() * 100000),
        category: it.category || fallbackCat,
        department: it.productType,
        name: it.productName.trim() || 'Jewellery Design',
        sku: it.sku.trim().toUpperCase() || (isOrig ? 'RM-OG-' : 'RM-IM-') + Math.floor(1000 + Math.random() * 8999),
        shortDescription: it.shortDescription || (isOrig ? 'Made to Order Original Gold' : 'Fine Imitation Jewellery'),
        description: it.fullDescription || it.shortDescription || (isOrig ? 'Bespoke original gold design crafted made to order.' : 'Fine micro-plated imitation jewellery.'),
        collection: it.collection || 'royal',
        price: isOrig ? 0 : Math.max(0, Math.round(imitPrice || 0)),
        compareAtPrice: !isOrig && Number.isFinite(imitCompare) && imitCompare > imitPrice ? Math.round(imitCompare) : undefined,
        stockQty: isOrig ? 0 : Math.max(0, Number(it.imitationStock) || 0),
        designStyle: it.designStyle || undefined,
        keywords: it.keywords || undefined,
        weightNotes: isOrig && it.weightNotes ? it.weightNotes : undefined,
        goldPurity: isOrig && it.purity ? it.purity : undefined,
        grossWeightGrams: isOrig && Number(it.grossWeightGrams) > 0 ? Number(it.grossWeightGrams) : undefined,
        netGoldWeightGrams: isOrig && Number(it.netGoldWeightGrams) > 0 ? Number(it.netGoldWeightGrams) : undefined,
        stoneWeightGrams: isOrig && Number(it.stoneWeightGrams) > 0 ? Number(it.stoneWeightGrams) : undefined,
        makingCharges: isOrig && Number(it.makingCharges) >= 0 && it.makingCharges !== '' ? Number(it.makingCharges) : undefined,
        hallmarkHuid: isOrig && it.hallmarkHuid ? it.hallmarkHuid : undefined,
        certificationInfo: isOrig && it.certificationInfo ? it.certificationInfo : undefined,
        imitationMaterial: !isOrig && it.imitationMaterial ? it.imitationMaterial : undefined,
        platingType: !isOrig && it.platingType ? it.platingType : undefined,
        colour: !isOrig && it.colour ? it.colour : undefined,
        sizeInfo: !isOrig && it.sizeInfo ? it.sizeInfo : undefined,
        imitationWeightGrams: !isOrig && Number(it.imitationWeightGrams) > 0 ? Number(it.imitationWeightGrams) : undefined,
        stoneDetails: !isOrig && it.stoneDetails ? it.stoneDetails : undefined,
        careInstructions: !isOrig && it.careInstructions ? it.careInstructions : undefined,
        isFeatured: false,
        isBestseller: false,
        isNewArrival: true,
        isActive: mode === 'publish',
        images: [it.dataUrl],
        gstPercent: !isOrig && Number.isFinite(Number(it.gstPercent)) ? Number(it.gstPercent) : 3,
        returnPolicy: it.returnPolicy || (isOrig ? 'Made to order — personalized quotation & sizing.' : 'Contact our Imitation Jewellery team for order assistance.'),
      });
      return { ...it, status: mode === 'publish' ? ('published' as const) : ('draft_saved' as const) };
    });

    if (createdProducts.length > 0) {
      onUpdateProducts([...createdProducts, ...products]);
    }
    setStagedItems(updatedStage);
    setSelectedStagedIds([]);
    setBulkNotice(
      `${mode === 'publish' ? 'Published' : 'Saved as draft'}: ${createdProducts.length}. Duplicates skipped: ${skipped}. Needs type/category/price review: ${failed}.`
    );
  };

  const editingMediaProduct =
    editingMediaProductId !== null ? products.find((p) => p.id === editingMediaProductId) ?? null : null;

  const handleSaveRates = (e: React.FormEvent) => {
    e.preventDefault();
    const nowLabel = new Date().toLocaleTimeString('en-IN', {
      day: '2-digit',
      month: 'short',
      hour: '2-digit',
      minute: '2-digit',
    });
    const nextRates = goldRates.map((r) => {
      const parsed = Number(rateDrafts[r.purity]);
      return Number.isFinite(parsed) && parsed > 0
        ? { ...r, ratePerGram: Math.round(parsed * 100) / 100, effectiveAt: nowLabel }
        : r;
    });
    onChangeGoldRateMode?.('manual');
    onUpdateGoldRates(nextRates);
    setRateMessage('Manual gold rates published. Storefront Daily Reference switched to Manual mode.');
  };

  const handleApplyLiveSettings = async (syncNow: boolean) => {
    const parsedPct = Math.max(-25, Math.min(50, Number(premiumDraft) || 0));
    onChangeGoldPremiumPct?.(parsedPct);
    onChangeGoldRateMode?.('live_online');
    if (!syncNow) {
      setRateMessage('Live Online Gold Rate auto-sync is enabled (updates every 30s).');
      return;
    }
    setIsFetchingLiveRate(true);
    setRateMessage('Fetching current online XAU/INR gold rate...');
    const live = await fetchLiveGoldRatesInr(parsedPct);
    setIsFetchingLiveRate(false);
    if (live) {
      onUpdateGoldRates(live);
      const map: Record<string, string> = {};
      live.forEach((r) => {
        map[r.purity] = String(r.ratePerGram);
      });
      setRateDrafts(map);
      setRateMessage(`Synced live online rates (24K: ${formatINR(live[0].ratePerGram)}/g).`);
    } else {
      setRateMessage('Could not reach live online gold feed right now. You may publish rates manually below.');
    }
  };

  const handleFetchLiveIntoForm = async () => {
    const parsedPct = Math.max(-25, Math.min(50, Number(premiumDraft) || 0));
    setIsFetchingLiveRate(true);
    setRateMessage('Fetching live online rate into form...');
    const live = await fetchLiveGoldRatesInr(parsedPct);
    setIsFetchingLiveRate(false);
    if (live) {
      const map: Record<string, string> = {};
      live.forEach((r) => {
        map[r.purity] = String(r.ratePerGram);
      });
      setRateDrafts(map);
      setRateMessage(`Live online rates loaded (24K: ${formatINR(live[0].ratePerGram)}/g). Edit if needed and click "Publish Manual Gold Rates".`);
    } else {
      setRateMessage('Could not reach live online gold feed right now.');
    }
  };

  return (
    <div className="flex min-h-screen flex-col bg-[#F6F3EE] text-[#1E1512] lg:flex-row">
      <aside className="flex w-full shrink-0 flex-col gap-1.5 bg-gradient-to-b from-[#231210] to-[#311216] p-4 text-[#FBF6EE] lg:w-[260px]">
        <div className="font-display mb-3 border-b border-[#E5C883]/20 px-3 pb-4 text-2xl font-bold text-[#E5C883]">
          RatnaMahal Atelier
        </div>
        {[
          { id: 'overview' as const, label: 'Overview', icon: LayoutDashboard },
          { id: 'products' as const, label: `Products (${products.length})`, icon: Package },
          { id: 'bulk_studio' as const, label: 'Bulk Design Studio', icon: FolderUp },
          { id: 'enquiries' as const, label: `Gold Enquiries (${enquiries.length})`, icon: MessageSquareQuote },
          { id: 'orders' as const, label: `Orders (${orders.length})`, icon: ShoppingBag },
          { id: 'gold_rates' as const, label: 'Gold Rates (Internal)', icon: Coins },
          { id: 'coupons' as const, label: `Coupons (${coupons.length})`, icon: Tag },
          { id: 'customers' as const, label: `Customers (${customers.length})`, icon: Users },
          { id: 'site_settings' as const, label: 'Site Settings', icon: Settings },
        ].map((nav) => {
          const Icon = nav.icon;
          return (
            <button
              key={nav.id}
              type="button"
              onClick={() => setSection(nav.id)}
              className={`flex items-center gap-2.5 rounded-md px-3.5 py-2.5 text-left text-xs font-medium whitespace-nowrap transition-colors ${
                section === nav.id
                  ? 'bg-[#C89B3C]/20 text-[#E5C883]'
                  : 'text-[#FBF6EE]/80 hover:bg-[#C89B3C]/10 hover:text-[#E5C883]'
              }`}
            >
              <Icon className="h-4 w-4 shrink-0" />
              {nav.label}
            </button>
          );
        })}

        <div className="mt-auto grid gap-2 border-t border-[#E5C883]/20 pt-4">
          <button
            type="button"
            onClick={onBackToStorefront}
            className="flex items-center gap-2 rounded-md px-3.5 py-2 text-xs font-medium text-[#FBF6EE]/85 hover:bg-white/10"
          >
            <ArrowLeft className="h-4 w-4" />
            View Storefront
          </button>
          <button
            type="button"
            onClick={handleAdminSignOut}
            className="flex items-center gap-2 rounded-md px-3.5 py-2 text-xs font-medium text-red-200 hover:bg-red-900/40"
          >
            <LogOut className="h-4 w-4" />
            Sign Out
          </button>
        </div>
      </aside>

      <main className="flex-1">
        <header className="flex flex-wrap items-center justify-between gap-4 border-b border-[#231210]/10 bg-white px-7 py-4">
          <div>
            <h1 className="font-display text-2xl font-semibold text-[#231410]">
              {section === 'overview' && 'Showroom Overview'}
              {section === 'products' && 'Jewellery Catalogue'}
              {section === 'bulk_studio' && 'Bulk Design Studio'}
              {section === 'enquiries' && 'Made-to-Order Gold Enquiries'}
              {section === 'orders' && 'Orders & Payment Verification'}
              {section === 'gold_rates' && 'Internal Gold Rate Manager'}
              {section === 'coupons' && 'Privilege Coupons'}
              {section === 'customers' && 'Registered Customers'}
              {section === 'site_settings' && 'Site Settings & Store Configuration'}
            </h1>
          </div>
          <div className="text-xs text-[#6C5D57]">
            Signed in as <strong className="text-[#4A0E1B]">{adminAccount.fullName}</strong> ({adminAccount.username})
          </div>
        </header>

        <div className="p-7">
          {section === 'overview' && (
            <>
              <div className="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <div className="rounded-lg border border-[#231210]/10 bg-white p-5">
                  <div className="text-xs text-[#6C5D57]">Gross Revenue</div>
                  <div className="font-mono-tabular mt-1 text-2xl font-bold text-[#4A0E1B]">{formatINR(kpis.totalRevenue)}</div>
                </div>
                <div className="rounded-lg border border-[#231210]/10 bg-white p-5">
                  <div className="text-xs text-[#6C5D57]">Total Orders</div>
                  <div className="font-mono-tabular mt-1 text-2xl font-bold text-[#4A0E1B]">{kpis.totalOrders}</div>
                </div>
                <div className="rounded-lg border border-[#231210]/10 bg-white p-5">
                  <div className="text-xs text-[#6C5D57]">Active Creations</div>
                  <div className="font-mono-tabular mt-1 text-2xl font-bold text-[#4A0E1B]">{kpis.activeCount}</div>
                </div>
                <div className="rounded-lg border border-[#231210]/10 bg-white p-5">
                  <div className="text-xs text-[#6C5D57]">Pending UTR Verifications</div>
                  <div className="font-mono-tabular mt-1 text-2xl font-bold text-[#4A0E1B]">{kpis.pendingPayments}</div>
                </div>
              </div>

              <div className="rounded-lg border border-[#231210]/10 bg-white p-6">
                <h2 className="font-display mb-4 text-xl font-semibold">Recent Orders</h2>
                <div className="overflow-x-auto">
                  <table className="w-full text-left text-xs">
                    <thead className="bg-[#FAF7F2] font-semibold">
                      <tr>
                        <th className="px-3 py-2.5">Order #</th>
                        <th className="px-3 py-2.5">Customer</th>
                        <th className="px-3 py-2.5">Status</th>
                        <th className="px-3 py-2.5">Payment</th>
                        <th className="px-3 py-2.5 text-right">Total</th>
                      </tr>
                    </thead>
                    <tbody className="divide-y divide-[#231210]/10">
                      {orders.slice(0, 8).map((o) => (
                        <tr key={o.id}>
                          <td className="font-mono-tabular px-3 py-2.5 font-semibold text-[#4A0E1B]">{o.orderNumber}</td>
                          <td className="px-3 py-2.5">{o.customerName}</td>
                          <td className="px-3 py-2.5 capitalize">{o.orderStatus}</td>
                          <td className="px-3 py-2.5 capitalize">{o.paymentStatus.replace('_', ' ')}</td>
                          <td className="font-mono-tabular px-3 py-2.5 text-right font-semibold">{formatINR(o.total)}</td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              </div>
            </>
          )}

          {section === 'products' && (
            <div className="space-y-6">
              <form onSubmit={handleAddProduct} className="rounded-lg border border-[#231210]/10 bg-white p-6">
                <h2 className="font-display mb-4 flex items-center gap-2 text-xl font-semibold">
                  <Plus className="h-4 w-4 text-[#4A0E1B]" /> Add Creation
                </h2>
                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                  <input
                    required
                    value={newProdName}
                    onChange={(e) => setNewProdName(e.target.value)}
                    placeholder="Product Name"
                    className="rounded border border-[#231210]/20 px-3 py-2 text-sm"
                  />
                  <input
                    required
                    value={newProdSku}
                    onChange={(e) => setNewProdSku(e.target.value)}
                    placeholder="SKU (e.g. RM-22K-099)"
                    className="rounded border border-[#231210]/20 px-3 py-2 text-sm"
                  />
                  <select
                    value={newProdDept}
                    onChange={(e) => setNewProdDept(e.target.value as Department)}
                    className="rounded border border-[#231210]/20 px-3 py-2 text-sm"
                  >
                    <option value="original_gold">Original Gold</option>
                    <option value="imitation_gold">Imitation Gold</option>
                  </select>
                  <select
                    value={newProdCat}
                    onChange={(e) => setNewProdCat(e.target.value)}
                    className="rounded border border-[#231210]/20 px-3 py-2 text-sm"
                  >
                    {CATEGORIES.map((c) => (
                      <option key={c.id} value={c.name}>{c.name}</option>
                    ))}
                  </select>
                  {newProdDept === 'original_gold' && (
                    <select
                      value={newProdPurity}
                      onChange={(e) => setNewProdPurity(e.target.value as GoldPurity)}
                      className="rounded border border-[#231210]/20 px-3 py-2 text-sm"
                    >
                      <option value="24K">24K Gold</option>
                      <option value="22K">22K Gold</option>
                      <option value="20K">20K Gold</option>
                      <option value="18K">18K Gold</option>
                    </select>
                  )}
                  {newProdDept === 'imitation_gold' && (
                    <>
                      <input
                        type="number"
                        required
                        min={1}
                        value={newProdPrice}
                        onChange={(e) => setNewProdPrice(e.target.value)}
                        placeholder="Price (INR)"
                        className="font-mono-tabular rounded border border-[#231210]/20 px-3 py-2 text-sm"
                      />
                      <input
                        type="number"
                        required
                        min={0}
                        value={newProdStock}
                        onChange={(e) => setNewProdStock(e.target.value)}
                        placeholder="Stock Qty"
                        className="font-mono-tabular rounded border border-[#231210]/20 px-3 py-2 text-sm"
                      />
                    </>
                  )}
                  <button type="submit" className="rounded bg-[#4A0E1B] px-4 py-2 text-xs font-semibold text-white hover:bg-[#320811]">
                    Add Product
                  </button>
                </div>

                {/* Product Image & Video Attachment Area */}
                <div className="mt-4 rounded-md border border-[#C89B3C]/40 bg-[#FAF7F2] p-4">
                  <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                      <div className="text-xs font-semibold text-[#231410]">Product Images &amp; Videos</div>
                      <div className="text-[11px] text-[#6C5D57]">
                        Upload JPG, PNG, WebP photos or MP4, WebM, MOV showcase videos, or paste external media links.
                      </div>
                    </div>
                    <label className="inline-flex cursor-pointer items-center gap-1.5 rounded border border-[#4A0E1B]/30 bg-white px-3 py-1.5 text-xs font-semibold text-[#4A0E1B] hover:border-[#4A0E1B]">
                      <Upload className="h-3.5 w-3.5" />
                      Upload Images / Videos
                      <input
                        type="file"
                        multiple
                        accept="image/jpeg,image/png,image/webp,video/mp4,video/webm,video/quicktime"
                        className="hidden"
                        onChange={(e) => {
                          void handleQueuedFiles(e.target.files, 'new');
                          e.target.value = '';
                        }}
                      />
                    </label>
                  </div>

                  <div className="mt-3 flex flex-wrap gap-2">
                    <select
                      value={newMediaType}
                      onChange={(e) => setNewMediaType(e.target.value as 'image' | 'video')}
                      className="rounded border border-[#231210]/20 bg-white px-2.5 py-1.5 text-xs"
                    >
                      <option value="image">Image URL</option>
                      <option value="video">Video URL</option>
                    </select>
                    <input
                      type="url"
                      value={newMediaUrl}
                      onChange={(e) => setNewMediaUrl(e.target.value)}
                      placeholder="https://... (optional image or video URL)"
                      className="min-w-[220px] flex-1 rounded border border-[#231210]/20 bg-white px-3 py-1.5 text-xs"
                    />
                    <button
                      type="button"
                      onClick={() => handleAddQueuedUrl('new')}
                      className="inline-flex items-center gap-1 rounded border border-[#C89B3C] bg-white px-3 py-1.5 text-xs font-semibold text-[#4A0E1B] hover:bg-[#FAF7F2]"
                    >
                      <Link2 className="h-3.5 w-3.5" /> Add URL
                    </button>
                  </div>

                  {newMediaError && (
                    <div className="mt-2 rounded bg-red-50 px-3 py-2 text-xs text-red-800">{newMediaError}</div>
                  )}

                  {(newProdImages.length > 0 || newProdVideos.length > 0) && (
                    <div className="mt-3 flex flex-wrap gap-3">
                      {newProdImages.map((src, idx) => (
                        <div key={`new-img-${idx}`} className="relative h-16 w-20 overflow-hidden rounded border border-[#C89B3C]/60 bg-white">
                          <img src={src} alt="" className="h-full w-full object-cover" />
                          <button
                            type="button"
                            onClick={() => setNewProdImages((prev) => prev.filter((_, i) => i !== idx))}
                            aria-label="Remove image"
                            className="absolute right-0.5 top-0.5 flex h-5 w-5 items-center justify-center rounded-full bg-[#231210]/80 text-white"
                          >
                            <X className="h-3 w-3" />
                          </button>
                        </div>
                      ))}
                      {newProdVideos.map((src, idx) => (
                        <div key={`new-vid-${idx}`} className="relative h-16 w-24 overflow-hidden rounded border border-[#4A0E1B]/50 bg-[#1B100E]">
                          <video src={src} muted playsInline className="h-full w-full object-cover" />
                          <span className="absolute bottom-0.5 left-1 text-[10px] font-semibold text-[#E5C883]">Video</span>
                          <button
                            type="button"
                            onClick={() => setNewProdVideos((prev) => prev.filter((_, i) => i !== idx))}
                            aria-label="Remove video"
                            className="absolute right-0.5 top-0.5 flex h-5 w-5 items-center justify-center rounded-full bg-[#231210]/80 text-white"
                          >
                            <X className="h-3 w-3" />
                          </button>
                        </div>
                      ))}
                    </div>
                  )}
                </div>
              </form>

              {editingMediaProduct && (
                <div className="rounded-lg border border-[#C89B3C] bg-white p-6 shadow-sm">
                  <div className="flex flex-wrap items-center justify-between gap-3 border-b border-[#231210]/10 pb-3">
                    <div>
                      <h3 className="font-display text-xl font-semibold text-[#4A0E1B]">
                        Manage Media — {editingMediaProduct.name}
                      </h3>
                      <p className="text-xs text-[#6C5D57]">
                        Add or remove product photography and showcase videos for this creation.
                      </p>
                    </div>
                    <button
                      type="button"
                      onClick={() => {
                        setEditingMediaProductId(null);
                        setEditMediaError('');
                      }}
                      className="rounded border border-[#231210]/20 px-3 py-1.5 text-xs font-semibold text-[#4A3E39] hover:bg-[#FAF7F2]"
                    >
                      Done
                    </button>
                  </div>

                  <div className="mt-4 flex flex-wrap items-center gap-3">
                    <label className="inline-flex cursor-pointer items-center gap-1.5 rounded bg-[#4A0E1B] px-3.5 py-2 text-xs font-semibold text-white hover:bg-[#320811]">
                      <Upload className="h-3.5 w-3.5" />
                      Upload Images / Videos
                      <input
                        type="file"
                        multiple
                        accept="image/jpeg,image/png,image/webp,video/mp4,video/webm,video/quicktime"
                        className="hidden"
                        onChange={(e) => {
                          void handleQueuedFiles(e.target.files, 'edit', editingMediaProduct.id);
                          e.target.value = '';
                        }}
                      />
                    </label>
                    <select
                      value={editMediaType}
                      onChange={(e) => setEditMediaType(e.target.value as 'image' | 'video')}
                      className="rounded border border-[#231210]/20 bg-white px-2.5 py-2 text-xs"
                    >
                      <option value="image">Image URL</option>
                      <option value="video">Video URL</option>
                    </select>
                    <input
                      type="url"
                      value={editMediaUrl}
                      onChange={(e) => setEditMediaUrl(e.target.value)}
                      placeholder="Paste image or video URL (https://...)"
                      className="min-w-[220px] flex-1 rounded border border-[#231210]/20 px-3 py-2 text-xs"
                    />
                    <button
                      type="button"
                      onClick={() => handleAddQueuedUrl('edit', editingMediaProduct.id)}
                      className="inline-flex items-center gap-1 rounded border border-[#C89B3C] px-3.5 py-2 text-xs font-semibold text-[#4A0E1B] hover:bg-[#FAF7F2]"
                    >
                      <Link2 className="h-3.5 w-3.5" /> Add URL
                    </button>
                  </div>

                  {editMediaError && (
                    <div className="mt-3 rounded bg-red-50 px-3 py-2 text-xs text-red-800">{editMediaError}</div>
                  )}

                  <div className="mt-5 grid gap-5 md:grid-cols-2">
                    <div>
                      <div className="mb-2 flex items-center gap-1.5 text-xs font-semibold text-[#231410]">
                        <ImageIcon className="h-3.5 w-3.5 text-[#4A0E1B]" /> Images ({editingMediaProduct.images.length})
                      </div>
                      <div className="flex flex-wrap gap-3">
                        {editingMediaProduct.images.map((imgSrc, idx) => (
                          <div key={`ed-img-${idx}`} className="w-28 rounded border border-[#231210]/15 bg-[#FAF7F2] p-1.5">
                            <img src={imgSrc} alt="" className="h-20 w-full rounded object-cover" />
                            <div className="mt-1.5 flex items-center justify-between text-[11px]">
                              <span className="font-semibold text-[#4A0E1B]">{idx === 0 ? 'Primary' : `#${idx + 1}`}</span>
                              {editingMediaProduct.images.length > 1 && (
                                <button
                                  type="button"
                                  onClick={() =>
                                    onUpdateProducts(
                                      products.map((item) =>
                                        item.id === editingMediaProduct.id
                                          ? { ...item, images: item.images.filter((_, i) => i !== idx) }
                                          : item
                                      )
                                    )
                                  }
                                  className="text-red-700 hover:underline"
                                >
                                  Remove
                                </button>
                              )}
                            </div>
                          </div>
                        ))}
                      </div>
                    </div>

                    <div>
                      <div className="mb-2 flex items-center gap-1.5 text-xs font-semibold text-[#231410]">
                        <Film className="h-3.5 w-3.5 text-[#4A0E1B]" /> Videos ({(editingMediaProduct.videos ?? []).length})
                      </div>
                      {(editingMediaProduct.videos ?? []).length === 0 ? (
                        <div className="rounded border border-dashed border-[#231210]/20 bg-[#FAF7F2] p-4 text-xs text-[#6C5D57]">
                          No product videos attached yet. Upload MP4, WebM, or MOV clips above.
                        </div>
                      ) : (
                        <div className="flex flex-wrap gap-3">
                          {(editingMediaProduct.videos ?? []).map((vidSrc, idx) => (
                            <div key={`ed-vid-${idx}`} className="w-40 rounded border border-[#231210]/15 bg-[#FAF7F2] p-1.5">
                              <video src={vidSrc} controls muted playsInline className="h-24 w-full rounded bg-black object-cover" />
                              <div className="mt-1.5 flex items-center justify-between text-[11px]">
                                <span className="font-semibold text-[#4A0E1B]">Video #{idx + 1}</span>
                                <button
                                  type="button"
                                  onClick={() =>
                                    onUpdateProducts(
                                      products.map((item) => {
                                        if (item.id !== editingMediaProduct.id) return item;
                                        const nextVideos = (item.videos ?? []).filter((_, i) => i !== idx);
                                        return { ...item, videos: nextVideos.length > 0 ? nextVideos : undefined };
                                      })
                                    )
                                  }
                                  className="text-red-700 hover:underline"
                                >
                                  Remove
                                </button>
                              </div>
                            </div>
                          ))}
                        </div>
                      )}
                    </div>
                  </div>
                </div>
              )}

              <div className="overflow-x-auto rounded-lg border border-[#231210]/10 bg-white">
                <table className="w-full text-left text-xs">
                  <thead className="bg-[#FAF7F2] font-semibold">
                    <tr>
                      <th className="px-4 py-3">Creation</th>
                      <th className="px-4 py-3">SKU</th>
                      <th className="px-4 py-3">Department</th>
                      <th className="px-4 py-3">Media</th>
                      <th className="px-4 py-3">Price</th>
                      <th className="px-4 py-3">Stock</th>
                      <th className="px-4 py-3">Visibility</th>
                      <th className="px-4 py-3 text-right">Action</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-[#231210]/10">
                    {products.map((p) => {
                      const videoCount = p.videos?.length ?? 0;
                      return (
                        <tr key={p.id}>
                          <td className="px-4 py-3 font-semibold">{p.name}</td>
                          <td className="font-mono-tabular px-4 py-3">{p.sku}</td>
                          <td className="px-4 py-3">{p.department === 'original_gold' ? `Original (${p.goldPurity})` : 'Imitation'}</td>
                          <td className="px-4 py-3">
                            <button
                              type="button"
                              onClick={() => {
                                setEditingMediaProductId(p.id);
                                setEditMediaError('');
                              }}
                              className="inline-flex items-center gap-1.5 rounded border border-[#C89B3C]/60 bg-[#FAF7F2] px-2.5 py-1 text-[11px] font-semibold text-[#4A0E1B] hover:border-[#4A0E1B]"
                            >
                              <ImageIcon className="h-3 w-3" />
                              {p.images.length} {p.images.length === 1 ? 'photo' : 'photos'}
                              {videoCount > 0 ? ` · ${videoCount} ${videoCount === 1 ? 'video' : 'videos'}` : ''}
                            </button>
                          </td>
                          <td className="font-mono-tabular px-4 py-3 font-semibold text-[#4A0E1B]">
                            {p.department === 'original_gold' ? 'Price on Request' : formatINR(p.price)}
                          </td>
                          <td className="font-mono-tabular px-4 py-3">
                            {p.department === 'original_gold' ? 'Made to Order' : p.stockQty}
                          </td>
                          <td className="px-4 py-3">
                            <button
                              type="button"
                              onClick={() =>
                                onUpdateProducts(
                                  products.map((item) => (item.id === p.id ? { ...item, isActive: !item.isActive } : item))
                                )
                              }
                              className={`rounded border px-2.5 py-1 text-[11px] font-semibold ${
                                p.isActive ? 'border-emerald-300 bg-emerald-50 text-emerald-800' : 'border-neutral-300 bg-neutral-100 text-neutral-700'
                              }`}
                            >
                              {p.isActive ? 'Active' : 'Hidden'}
                            </button>
                          </td>
                          <td className="px-4 py-3 text-right">
                            <button
                              type="button"
                              onClick={() => {
                                if (editingMediaProductId === p.id) setEditingMediaProductId(null);
                                onUpdateProducts(products.filter((item) => item.id !== p.id));
                              }}
                              aria-label={`Delete ${p.name}`}
                              className="text-red-700 hover:text-red-900"
                            >
                              <Trash2 className="inline h-4 w-4" />
                            </button>
                          </td>
                        </tr>
                      );
                    })}
                  </tbody>
                </table>
              </div>
            </div>
          )}

          {section === 'bulk_studio' && (
            <div className="space-y-5">
              <div className="rounded-lg border border-[#231210]/10 bg-white p-6">
                <div className="flex flex-wrap items-center justify-between gap-3">
                  <div>
                    <h2 className="font-display text-xl font-semibold text-[#4A0E1B]">Bulk Design Studio</h2>
                    <p className="text-xs text-[#6C5D57]">
                      Select multiple jewellery photos to stage cards immediately with complete dynamic Real Gold (Made-to-Order) and Imitation Gold specification, pricing, and inventory sections.
                    </p>
                  </div>
                  <div className="flex flex-wrap items-center gap-2">
                    <button
                      type="button"
                      onClick={() => setSection('site_settings')}
                      className="inline-flex items-center gap-1.5 rounded border border-[#C89B3C] bg-[#FAF7F2] px-3 py-2 text-xs font-semibold text-[#4A0E1B] hover:bg-[#F3E9D2]"
                    >
                      <Sparkles className="h-3.5 w-3.5" />
                      Site Settings → AI Scanner
                    </button>
                    <label className="inline-flex cursor-pointer items-center gap-1.5 rounded bg-[#4A0E1B] px-4 py-2 text-xs font-semibold text-white hover:bg-[#320811]">
                      <Upload className="h-3.5 w-3.5" />
                      Select Multiple Images
                      <input
                        type="file"
                        multiple
                        accept="image/jpeg,image/png,image/webp"
                        className="hidden"
                        onChange={(e) => {
                          void handleBulkFilesUpload(e.target.files);
                          e.target.value = '';
                        }}
                      />
                    </label>
                  </div>
                </div>

                {bulkNotice && (
                  <div className="mt-3 rounded border border-emerald-200 bg-emerald-50 px-3 py-2 text-xs text-emerald-900">
                    {bulkNotice}
                  </div>
                )}

                <div className="mt-4 flex flex-wrap items-center gap-2 rounded-md border border-[#C89B3C]/40 bg-[#FAF7F2] p-3 text-xs">
                  <button
                    type="button"
                    onClick={() => setSelectedStagedIds(stagedItems.filter((s) => s.status === 'awaiting_review').map((s) => s.id))}
                    className="rounded border border-[#231210]/20 bg-white px-2.5 py-1 font-semibold"
                  >
                    Select Pending
                  </button>
                  <select value={bulkCatVal} onChange={(e) => setBulkCatVal(e.target.value)} className="rounded border border-[#231210]/20 bg-white px-2 py-1">
                    {CATEGORIES.map((c) => <option key={c.id} value={c.name}>{c.name}</option>)}
                  </select>
                  <button
                    type="button"
                    onClick={() =>
                      setStagedItems((prev) =>
                        prev.map((it) =>
                          selectedStagedIds.includes(it.id) && isCategoryCompat(bulkCatVal, it.productType)
                            ? { ...it, category: bulkCatVal }
                            : it
                        )
                      )
                    }
                    className="rounded border border-[#231210]/20 bg-white px-2.5 py-1 font-semibold"
                  >
                    Apply Category
                  </button>
                  <select value={bulkTypeVal} onChange={(e) => setBulkTypeVal(e.target.value as Department)} className="rounded border border-[#231210]/20 bg-white px-2 py-1">
                    <option value="original_gold">Real Gold (Made to Order)</option>
                    <option value="imitation_gold">Imitation Gold (Online)</option>
                  </select>
                  <button
                    type="button"
                    onClick={() => setStagedItems((prev) => prev.map((it) => selectedStagedIds.includes(it.id) ? { ...it, productType: bulkTypeVal } : it))}
                    className="rounded border border-[#231210]/20 bg-white px-2.5 py-1 font-semibold"
                  >
                    Apply Type
                  </button>
                  <button type="button" onClick={() => handleBulkImport('draft')} className="ml-auto rounded bg-[#D5AA4D] px-3 py-1 font-semibold text-[#1A0F0A]">
                    Save Selected as Draft
                  </button>
                  <button type="button" onClick={() => handleBulkImport('publish')} className="rounded bg-[#4A0E1B] px-3 py-1 font-semibold text-white">
                    Publish Selected Together
                  </button>
                </div>
              </div>

              {stagedItems.length === 0 ? (
                <div className="rounded-lg border border-dashed border-[#C89B3C]/60 bg-white p-10 text-center text-xs text-[#6C5D57]">
                  Click <strong>Select Multiple Images</strong> above to stage jewellery photos into complete dynamic product cards.
                </div>
              ) : (
                <div className="grid gap-5 md:grid-cols-2">
                  {stagedItems.map((it) => {
                    const locked = it.status === 'published' || it.status === 'draft_saved';
                    const isReal = it.productType === 'original_gold';
                    const isImit = it.productType === 'imitation_gold';
                    const pNum = parseFloat(it.imitationPrice);
                    const cNum = parseFloat(it.imitationComparePrice);
                    const discPct = Number.isFinite(pNum) && Number.isFinite(cNum) && pNum > 0 && cNum > pNum ? Math.round(((cNum - pNum) / cNum) * 100) : 0;
                    const patch = (fields: Partial<StagedDesignItem>) =>
                      setStagedItems((prev) => prev.map((x) => (x.id === it.id ? { ...x, ...fields } : x)));

                    return (
                      <div key={it.id} className="overflow-hidden rounded-lg border border-[#231210]/15 bg-white shadow-sm">
                        <div className="relative h-48 bg-[#FAF7F2]">
                          {!locked && (
                            <input
                              type="checkbox"
                              checked={selectedStagedIds.includes(it.id)}
                              onChange={(e) =>
                                setSelectedStagedIds((prev) =>
                                  e.target.checked ? [...prev, it.id] : prev.filter((x) => x !== it.id)
                                )
                              }
                              className="absolute top-2.5 left-2.5 h-4 w-4 accent-[#4A0E1B]"
                            />
                          )}
                          <img src={it.dataUrl} alt={it.imageAltText || it.productName} className="h-full w-full object-cover" />
                          <span className="absolute top-2.5 right-2.5 rounded bg-white/95 px-2 py-0.5 text-[10px] font-bold uppercase text-[#4A0E1B]">
                            {it.status.replace('_', ' ')}
                          </span>
                        </div>
                        <div className="flex items-center justify-between border-b border-[#EFE7DC] bg-[#FAF7F2] px-3 py-1.5 text-[11px] font-semibold text-[#5A3E0C]">
                          <span>{it.aiStatus === 'approved' ? 'Approved' : 'Pending Server AI Scan (PHP)'}</span>
                          <span className="truncate pl-2 font-normal text-[#6C5D57]">Ref: {it.filename}</span>
                        </div>

                        <div className="grid gap-2.5 p-3 text-xs">
                          {it.isDuplicate && (
                            <div className="rounded bg-amber-50 px-2.5 py-1.5 text-[11px] font-semibold text-amber-800">
                              Duplicate image detected in batch
                            </div>
                          )}

                          {/* 1. Product Information */}
                          <details open className="rounded border border-[#ECE3D6] bg-[#FFFEFC]">
                            <summary className="cursor-pointer bg-[#FAF7F2] px-2.5 py-2 text-[11px] font-bold text-[#4A0E1B]">
                              1. Product Information
                            </summary>
                            <div className="grid gap-2 p-2.5">
                              <div>
                                <label className="mb-0.5 block text-[10px] font-semibold text-[#6C5D57]">Product Name *</label>
                                <input
                                  disabled={locked}
                                  value={it.productName}
                                  onChange={(e) => patch({ productName: e.target.value })}
                                  className="w-full rounded border border-[#231210]/20 px-2 py-1.5"
                                />
                              </div>
                              <div className="grid grid-cols-2 gap-2">
                                <div>
                                  <label className="mb-0.5 block text-[10px] font-semibold text-[#6C5D57]">Product Type *</label>
                                  <select
                                    disabled={locked}
                                    value={it.productType}
                                    onChange={(e) => patch({ productType: e.target.value as StagedDesignItem['productType'] })}
                                    className="w-full rounded border border-[#231210]/20 px-2 py-1.5"
                                  >
                                    <option value="unassigned">-- Confirm Type --</option>
                                    <option value="original_gold">Real Gold (Made to Order)</option>
                                    <option value="imitation_gold">Imitation Gold (Online)</option>
                                  </select>
                                </div>
                                <div>
                                  <label className="mb-0.5 block text-[10px] font-semibold text-[#6C5D57]">Category *</label>
                                  <select
                                    disabled={locked}
                                    value={it.category}
                                    onChange={(e) => patch({ category: e.target.value })}
                                    className="w-full rounded border border-[#231210]/20 px-2 py-1.5"
                                  >
                                    <option value="">-- Select Category --</option>
                                    {CATEGORIES.map((c) => {
                                      const compat = isCategoryCompat(c.name, it.productType);
                                      return (
                                        <option key={c.id} value={c.name} disabled={!compat && it.category !== c.name}>
                                          {c.name} {!compat ? '(incompatible)' : ''}
                                        </option>
                                      );
                                    })}
                                  </select>
                                </div>
                              </div>
                              <div className="grid grid-cols-2 gap-2">
                                <div>
                                  <label className="mb-0.5 block text-[10px] font-semibold text-[#6C5D57]">Collection Tag</label>
                                  <select
                                    disabled={locked}
                                    value={it.collection}
                                    onChange={(e) => patch({ collection: e.target.value as JewelleryProduct['collection'] })}
                                    className="w-full rounded border border-[#231210]/20 px-2 py-1.5"
                                  >
                                    <option value="royal">Royal</option>
                                    <option value="bridal">Bridal</option>
                                    <option value="festive">Festive</option>
                                    <option value="daily_wear">Daily Wear</option>
                                    <option value="party_wear">Party Wear</option>
                                    <option value="limited_edition">Limited Edition</option>
                                  </select>
                                </div>
                                <div>
                                  <label className="mb-0.5 block text-[10px] font-semibold text-[#6C5D57]">SKU (Optional)</label>
                                  <input
                                    disabled={locked}
                                    value={it.sku}
                                    onChange={(e) => patch({ sku: e.target.value })}
                                    placeholder="Auto-generated if blank"
                                    className="w-full rounded border border-[#231210]/20 px-2 py-1.5"
                                  />
                                </div>
                              </div>
                              <div>
                                <label className="mb-0.5 block text-[10px] font-semibold text-[#6C5D57]">Short Description</label>
                                <input
                                  disabled={locked}
                                  value={it.shortDescription}
                                  onChange={(e) => patch({ shortDescription: e.target.value })}
                                  placeholder="Concise summary shown on product card"
                                  className="w-full rounded border border-[#231210]/20 px-2 py-1.5"
                                />
                              </div>
                              <div>
                                <label className="mb-0.5 block text-[10px] font-semibold text-[#6C5D57]">Full Description</label>
                                <textarea
                                  rows={2}
                                  disabled={locked}
                                  value={it.fullDescription}
                                  onChange={(e) => patch({ fullDescription: e.target.value })}
                                  placeholder="Detailed jewellery description"
                                  className="w-full rounded border border-[#231210]/20 px-2 py-1.5"
                                />
                              </div>
                            </div>
                          </details>

                          {/* 2. Dynamic Jewellery Specifications */}
                          <details open className="rounded border border-[#ECE3D6] bg-[#FFFEFC]">
                            <summary className="cursor-pointer bg-[#FAF7F2] px-2.5 py-2 text-[11px] font-bold text-[#4A0E1B]">
                              2. Jewellery Specifications ({isReal ? 'Real Gold · Made to Order' : isImit ? 'Imitation Gold' : 'Select Product Type'})
                            </summary>
                            <div className="grid gap-2 p-2.5">
                              {!isReal && !isImit && (
                                <div className="rounded border border-dashed border-[#D4C9BC] bg-[#FAF7F2] p-2.5 text-center text-[11px] text-[#6C5D57]">
                                  Select Real Gold or Imitation Gold above to reveal division-specific specifications.
                                </div>
                              )}
                              {isReal && (
                                <>
                                  <div className="rounded border border-[#E5C883] bg-[#FBF7EE] px-2.5 py-1.5 text-[11px] text-[#5A3E0C]">
                                    <strong>Craftsmanship:</strong> Made to Order – Original Gold · <strong>Price on Request</strong> · Pricing &amp; Stock Hidden
                                  </div>
                                  <div className="grid grid-cols-2 gap-2">
                                    <div>
                                      <label className="mb-0.5 block text-[10px] font-semibold text-[#6C5D57]">Reference Purity</label>
                                      <select
                                        disabled={locked}
                                        value={it.purity}
                                        onChange={(e) => patch({ purity: e.target.value as '' | GoldPurity })}
                                        className="w-full rounded border border-[#231210]/20 px-2 py-1.5"
                                      >
                                        <option value="">Not Specified</option>
                                        <option value="22K">22K (916)</option>
                                        <option value="18K">18K (750)</option>
                                        <option value="20K">20K (833)</option>
                                        <option value="24K">24K (999)</option>
                                      </select>
                                    </div>
                                    <div>
                                      <label className="mb-0.5 block text-[10px] font-semibold text-[#6C5D57]">Approx. Weight Note</label>
                                      <input
                                        disabled={locked}
                                        value={it.weightNotes}
                                        onChange={(e) => patch({ weightNotes: e.target.value })}
                                        placeholder="e.g. ~22g–26g"
                                        className="w-full rounded border border-[#231210]/20 px-2 py-1.5"
                                      />
                                    </div>
                                  </div>
                                  <div className="grid grid-cols-2 gap-2">
                                    <div>
                                      <label className="mb-0.5 block text-[10px] font-semibold text-[#6C5D57]">Hallmark / HUID</label>
                                      <input
                                        disabled={locked}
                                        value={it.hallmarkHuid}
                                        onChange={(e) => patch({ hallmarkHuid: e.target.value })}
                                        placeholder="Optional HUID"
                                        className="w-full rounded border border-[#231210]/20 px-2 py-1.5"
                                      />
                                    </div>
                                    <div>
                                      <label className="mb-0.5 block text-[10px] font-semibold text-[#6C5D57]">Certification</label>
                                      <input
                                        disabled={locked}
                                        value={it.certificationInfo}
                                        onChange={(e) => patch({ certificationInfo: e.target.value })}
                                        placeholder="e.g. BIS Hallmarked"
                                        className="w-full rounded border border-[#231210]/20 px-2 py-1.5"
                                      />
                                    </div>
                                  </div>
                                  <div>
                                    <label className="mb-0.5 block text-[10px] font-semibold text-[#6C5D57]">Customization / Service Note</label>
                                    <input
                                      disabled={locked}
                                      value={it.returnPolicy}
                                      onChange={(e) => patch({ returnPolicy: e.target.value })}
                                      placeholder="Made to order customization note"
                                      className="w-full rounded border border-[#231210]/20 px-2 py-1.5"
                                    />
                                  </div>
                                </>
                              )}
                              {isImit && (
                                <>
                                  <div className="grid grid-cols-2 gap-2">
                                    <div>
                                      <label className="mb-0.5 block text-[10px] font-semibold text-[#6C5D57]">Base Material</label>
                                      <input
                                        disabled={locked}
                                        value={it.imitationMaterial}
                                        onChange={(e) => patch({ imitationMaterial: e.target.value })}
                                        placeholder="e.g. Brass / Copper Alloy"
                                        className="w-full rounded border border-[#231210]/20 px-2 py-1.5"
                                      />
                                    </div>
                                    <div>
                                      <label className="mb-0.5 block text-[10px] font-semibold text-[#6C5D57]">Plating Type</label>
                                      <input
                                        disabled={locked}
                                        value={it.platingType}
                                        onChange={(e) => patch({ platingType: e.target.value })}
                                        placeholder="e.g. Antique Gold-Tone"
                                        className="w-full rounded border border-[#231210]/20 px-2 py-1.5"
                                      />
                                    </div>
                                  </div>
                                  <div className="grid grid-cols-2 gap-2">
                                    <div>
                                      <label className="mb-0.5 block text-[10px] font-semibold text-[#6C5D57]">Colour &amp; Finish</label>
                                      <input
                                        disabled={locked}
                                        value={it.colour}
                                        onChange={(e) => patch({ colour: e.target.value })}
                                        placeholder="e.g. Champagne Gold"
                                        className="w-full rounded border border-[#231210]/20 px-2 py-1.5"
                                      />
                                    </div>
                                    <div>
                                      <label className="mb-0.5 block text-[10px] font-semibold text-[#6C5D57]">Size / Dimensions</label>
                                      <input
                                        disabled={locked}
                                        value={it.sizeInfo}
                                        onChange={(e) => patch({ sizeInfo: e.target.value })}
                                        placeholder="e.g. Adjustable / 2.6"
                                        className="w-full rounded border border-[#231210]/20 px-2 py-1.5"
                                      />
                                    </div>
                                  </div>
                                  <div className="grid grid-cols-2 gap-2">
                                    <div>
                                      <label className="mb-0.5 block text-[10px] font-semibold text-[#6C5D57]">Weight (g)</label>
                                      <input
                                        type="number"
                                        step="0.01"
                                        disabled={locked}
                                        value={it.imitationWeightGrams}
                                        onChange={(e) => patch({ imitationWeightGrams: e.target.value })}
                                        placeholder="e.g. 28.5"
                                        className="w-full rounded border border-[#231210]/20 px-2 py-1.5"
                                      />
                                    </div>
                                    <div>
                                      <label className="mb-0.5 block text-[10px] font-semibold text-[#6C5D57]">Stone Details</label>
                                      <input
                                        disabled={locked}
                                        value={it.stoneDetails}
                                        onChange={(e) => patch({ stoneDetails: e.target.value })}
                                        placeholder="e.g. Kemp, AD & Pearls"
                                        className="w-full rounded border border-[#231210]/20 px-2 py-1.5"
                                      />
                                    </div>
                                  </div>
                                  <div>
                                    <label className="mb-0.5 block text-[10px] font-semibold text-[#6C5D57]">Care Instructions</label>
                                    <textarea
                                      rows={2}
                                      disabled={locked}
                                      value={it.careInstructions}
                                      onChange={(e) => patch({ careInstructions: e.target.value })}
                                      placeholder="Keep away from water & perfume; store in a dry pouch."
                                      className="w-full rounded border border-[#231210]/20 px-2 py-1.5"
                                    />
                                  </div>
                                </>
                              )}
                            </div>
                          </details>

                          {/* 3. Pricing & Inventory — ONLY FOR IMITATION GOLD (COMPLETELY HIDDEN FOR REAL GOLD) */}
                          {isImit && (
                            <details open className="rounded border border-[#ECE3D6] bg-[#FFFEFC]">
                              <summary className="flex cursor-pointer items-center justify-between bg-[#FAF7F2] px-2.5 py-2 text-[11px] font-bold text-[#4A0E1B]">
                                <span>3. Pricing &amp; Inventory (Imitation Only)</span>
                                {discPct > 0 && (
                                  <span className="rounded bg-emerald-100 px-1.5 py-0.5 text-[10px] font-bold text-emerald-800">
                                    {discPct}% OFF
                                  </span>
                                )}
                              </summary>
                              <div className="grid gap-2 p-2.5">
                                <div className="grid grid-cols-2 gap-2">
                                  <div>
                                    <label className="mb-0.5 block text-[10px] font-semibold text-[#6C5D57]">Selling Price (₹) *</label>
                                    <input
                                      type="number"
                                      disabled={locked}
                                      value={it.imitationPrice}
                                      onChange={(e) => patch({ imitationPrice: e.target.value })}
                                      placeholder="e.g. 1499"
                                      className="w-full rounded border border-[#231210]/20 px-2 py-1.5"
                                    />
                                  </div>
                                  <div>
                                    <label className="mb-0.5 block text-[10px] font-semibold text-[#6C5D57]">Compare-At Price (₹)</label>
                                    <input
                                      type="number"
                                      disabled={locked}
                                      value={it.imitationComparePrice}
                                      onChange={(e) => patch({ imitationComparePrice: e.target.value })}
                                      placeholder="Optional MRP"
                                      className="w-full rounded border border-[#231210]/20 px-2 py-1.5"
                                    />
                                  </div>
                                </div>
                                <div className="grid grid-cols-2 gap-2">
                                  <div>
                                    <label className="mb-0.5 block text-[10px] font-semibold text-[#6C5D57]">Stock Quantity</label>
                                    <input
                                      type="number"
                                      disabled={locked}
                                      value={it.imitationStock}
                                      onChange={(e) => patch({ imitationStock: e.target.value })}
                                      className="w-full rounded border border-[#231210]/20 px-2 py-1.5"
                                    />
                                  </div>
                                  <div>
                                    <label className="mb-0.5 block text-[10px] font-semibold text-[#6C5D57]">Availability Status</label>
                                    <select
                                      disabled={locked}
                                      value={it.imitationAvailability}
                                      onChange={(e) => patch({ imitationAvailability: e.target.value as StagedDesignItem['imitationAvailability'] })}
                                      className="w-full rounded border border-[#231210]/20 px-2 py-1.5"
                                    >
                                      <option value="in_stock">In Stock</option>
                                      <option value="out_of_stock">Out of Stock</option>
                                      <option value="made_to_order">Made to Order</option>
                                    </select>
                                  </div>
                                </div>
                              </div>
                            </details>
                          )}

                          {/* 4. SEO & Keywords */}
                          <details className="rounded border border-[#ECE3D6] bg-[#FFFEFC]">
                            <summary className="cursor-pointer bg-[#FAF7F2] px-2.5 py-2 text-[11px] font-bold text-[#4A0E1B]">
                              4. SEO &amp; Keywords
                            </summary>
                            <div className="grid gap-2 p-2.5">
                              <div className="grid grid-cols-2 gap-2">
                                <input
                                  disabled={locked}
                                  value={it.designStyle}
                                  onChange={(e) => patch({ designStyle: e.target.value })}
                                  placeholder="Design Style (e.g. Temple Nakshi)"
                                  className="w-full rounded border border-[#231210]/20 px-2 py-1.5"
                                />
                                <input
                                  disabled={locked}
                                  value={it.keywords}
                                  onChange={(e) => patch({ keywords: e.target.value })}
                                  placeholder="Keywords (bridal, kundan...)"
                                  className="w-full rounded border border-[#231210]/20 px-2 py-1.5"
                                />
                              </div>
                              <input
                                disabled={locked}
                                value={it.imageAltText}
                                onChange={(e) => patch({ imageAltText: e.target.value })}
                                placeholder="Image Alt Text (SEO & Accessibility)"
                                className="w-full rounded border border-[#231210]/20 px-2 py-1.5"
                              />
                            </div>
                          </details>
                        </div>
                      </div>
                    );
                  })}
                </div>
              )}
            </div>
          )}

          {section === 'enquiries' && (
            <div className="space-y-4">
              {enquiries.length === 0 ? (
                <div className="rounded-lg border border-[#231210]/10 bg-white p-8 text-center text-xs text-[#6C5D57]">
                  No Made-to-Order Real Gold enquiries received yet. Submit a quote request from any Real Gold product modal to preview it here.
                </div>
              ) : (
                enquiries.map((enq) => (
                  <div key={enq.id} className="rounded-lg border border-[#231210]/10 bg-white p-5 text-xs">
                    <div className="flex flex-wrap items-center justify-between gap-2 border-b border-[#231210]/10 pb-3">
                      <div>
                        <span className="font-mono-tabular font-bold text-[#4A0E1B]">{enq.enquiryNumber}</span> ·{' '}
                        <strong>{enq.productName}</strong> ({enq.sku})
                      </div>
                      <select
                        value={enq.status}
                        onChange={(e) =>
                          onUpdateEnquiries(
                            enquiries.map((x) => (x.id === enq.id ? { ...x, status: e.target.value as EnquiryStatus } : x))
                          )
                        }
                        className="rounded border border-[#231210]/20 px-2 py-1 text-xs font-semibold"
                      >
                        <option value="new">New</option>
                        <option value="contacted">Contacted</option>
                        <option value="quoted">Quoted</option>
                        <option value="confirmed">Confirmed</option>
                        <option value="completed">Completed</option>
                        <option value="closed">Closed</option>
                      </select>
                    </div>
                    <div className="mt-3 grid gap-2 sm:grid-cols-2">
                      <div><strong>Customer:</strong> {enq.customerName} ({enq.contactNumber})</div>
                      <div><strong>Purity / Weight:</strong> {enq.preferredPurity || 'Discuss'} · {enq.approxWeight || 'Flexible'}</div>
                      {enq.customizationNotes && <div className="sm:col-span-2"><strong>Customization:</strong> {enq.customizationNotes}</div>}
                      {enq.message && <div className="sm:col-span-2"><strong>Message:</strong> {enq.message}</div>}
                    </div>
                  </div>
                ))
              )}
            </div>
          )}

          {section === 'orders' && (
            <div className="overflow-x-auto rounded-lg border border-[#231210]/10 bg-white">
              <table className="w-full text-left text-xs">
                <thead className="bg-[#FAF7F2] font-semibold">
                  <tr>
                    <th className="px-4 py-3">Order #</th>
                    <th className="px-4 py-3">Customer</th>
                    <th className="px-4 py-3">Payment Method</th>
                    <th className="px-4 py-3">Payment Status</th>
                    <th className="px-4 py-3">Order Status</th>
                    <th className="px-4 py-3 text-right">Total</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-[#231210]/10">
                  {orders.map((o) => (
                    <tr key={o.id}>
                      <td className="font-mono-tabular px-4 py-3 font-semibold text-[#4A0E1B]">{o.orderNumber}</td>
                      <td className="px-4 py-3">
                        <div className="font-semibold">{o.customerName}</div>
                        <div className="text-[#6C5D57]">{o.customerPhone}</div>
                      </td>
                      <td className="px-4 py-3">
                        {o.paymentMethod === 'cod' ? 'Cash on Delivery' : `Bank / UPI${o.transactionReference ? ` (${o.transactionReference})` : ''}`}
                      </td>
                      <td className="px-4 py-3">
                        <select
                          value={o.paymentStatus}
                          onChange={(e) =>
                            onUpdateOrders(
                              orders.map((x) =>
                                x.id === o.id ? { ...x, paymentStatus: e.target.value as OrderRecord['paymentStatus'] } : x
                              )
                            )
                          }
                          className="rounded border border-[#231210]/20 bg-white px-2 py-1 text-xs"
                        >
                          <option value="pending">Pending</option>
                          <option value="verification_pending">Verification Pending</option>
                          <option value="verified">Verified</option>
                          <option value="failed">Failed</option>
                        </select>
                      </td>
                      <td className="px-4 py-3">
                        <select
                          value={o.orderStatus}
                          onChange={(e) =>
                            onUpdateOrders(
                              orders.map((x) =>
                                x.id === o.id ? { ...x, orderStatus: e.target.value as OrderRecord['orderStatus'] } : x
                              )
                            )
                          }
                          className="rounded border border-[#231210]/20 bg-white px-2 py-1 text-xs"
                        >
                          <option value="pending">Pending</option>
                          <option value="confirmed">Confirmed</option>
                          <option value="processing">Processing</option>
                          <option value="shipped">Shipped</option>
                          <option value="delivered">Delivered</option>
                          <option value="cancelled">Cancelled</option>
                          <option value="returned">Returned</option>
                        </select>
                      </td>
                      <td className="font-mono-tabular px-4 py-3 text-right font-semibold">{formatINR(o.total)}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}

          {section === 'gold_rates' && (
            <div className="grid max-w-[660px] gap-6">
              <div className="rounded-lg border border-[#231210]/10 bg-white p-6">
                <h2 className="font-display mb-2 text-xl font-semibold">Internal Bullion Reference &amp; Auto-Sync (Admin Only)</h2>
                <p className="mb-4 text-xs text-[#6C5D57]">
                  Kept private for internal gold quote calculations. Public gold-rate displays are hidden from shoppers under Made-to-Order Gold mode.
                </p>
                {rateMessage && (
                  <div className="mb-4 rounded bg-emerald-50 p-3 text-xs text-emerald-900">{rateMessage}</div>
                )}
                <div className="flex flex-wrap items-end gap-3">
                  <div>
                    <label className="mb-1 block text-xs font-semibold text-[#231210]">Reference Mode</label>
                    <select
                      value={goldRateMode}
                      onChange={(e) => {
                        const nextMode = e.target.value === 'manual' ? 'manual' : 'live_online';
                        onChangeGoldRateMode?.(nextMode);
                        setRateMessage(
                          nextMode === 'live_online'
                            ? 'Switched to Live Online Auto-Sync mode.'
                            : 'Switched to Manual Admin Rates mode.'
                        );
                      }}
                      className="rounded border border-[#231210]/20 px-3 py-2 text-xs"
                    >
                      <option value="live_online">Live Online Auto-Sync (Every 30s)</option>
                      <option value="manual">Manual Showroom Rates Only</option>
                    </select>
                  </div>
                  <div className="w-40">
                    <label className="mb-1 block text-xs font-semibold text-[#231210]">Market Adjustment (%)</label>
                    <input
                      type="number"
                      step="0.1"
                      min={-25}
                      max={50}
                      value={premiumDraft}
                      onChange={(e) => setPremiumDraft(e.target.value)}
                      className="font-mono-tabular w-full rounded border border-[#231210]/20 px-3 py-2 text-xs"
                    />
                  </div>
                  <button
                    type="button"
                    disabled={isFetchingLiveRate}
                    onClick={() => handleApplyLiveSettings(true)}
                    className="rounded bg-[#C89B3C] px-4 py-2 text-xs font-semibold text-[#231210] hover:bg-[#b5892f] disabled:opacity-60"
                  >
                    {isFetchingLiveRate ? 'Syncing...' : 'Sync Live Online Rate Now'}
                  </button>
                </div>
              </div>

              <form onSubmit={handleSaveRates} className="rounded-lg border border-[#231210]/10 bg-white p-6">
                <div className="mb-4 flex flex-wrap items-center justify-between gap-2">
                  <h2 className="font-display text-xl font-semibold">Manual Gold Rate Entry (₹/g)</h2>
                  <button
                    type="button"
                    disabled={isFetchingLiveRate}
                    onClick={handleFetchLiveIntoForm}
                    className="rounded border border-[#4A0E1B]/25 px-3 py-1.5 text-xs font-semibold text-[#4A0E1B] hover:bg-[#FAF7F2] disabled:opacity-60"
                  >
                    Fetch Live Online Price into Form
                  </button>
                </div>
                <div className="grid gap-3">
                  {goldRates.map((r) => (
                    <div key={r.purity} className="flex items-center justify-between gap-4 border-b border-[#231210]/10 pb-3">
                      <div>
                        <div className="font-semibold text-[#4A0E1B]">{r.purity} Gold</div>
                        <div className="text-xs text-[#6C5D57]">Effective: {r.effectiveAt}</div>
                      </div>
                      <input
                        type="number"
                        step="0.01"
                        min={1}
                        required
                        value={rateDrafts[r.purity] ?? ''}
                        onChange={(e) => setRateDrafts((prev) => ({ ...prev, [r.purity]: e.target.value }))}
                        className="font-mono-tabular w-36 rounded border border-[#231210]/20 px-3 py-2 text-right text-sm"
                      />
                    </div>
                  ))}
                </div>
                <button type="submit" className="mt-5 rounded bg-[#4A0E1B] px-5 py-2.5 text-xs font-semibold text-white hover:bg-[#320811]">
                  Publish Manual Gold Rates
                </button>
              </form>
            </div>
          )}

          {section === 'coupons' && (
            <div className="overflow-x-auto rounded-lg border border-[#231210]/10 bg-white">
              <table className="w-full text-left text-xs">
                <thead className="bg-[#FAF7F2] font-semibold">
                  <tr>
                    <th className="px-4 py-3">Code</th>
                    <th className="px-4 py-3">Benefit</th>
                    <th className="px-4 py-3">Min Order</th>
                    <th className="px-4 py-3">Department</th>
                    <th className="px-4 py-3 text-right">Status</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-[#231210]/10">
                  {coupons.map((c) => (
                    <tr key={c.code}>
                      <td className="font-mono-tabular px-4 py-3 font-bold text-[#4A0E1B]">{c.code}</td>
                      <td className="px-4 py-3">{c.type === 'percentage' ? `${c.value}% Off` : formatINR(c.value)}</td>
                      <td className="font-mono-tabular px-4 py-3">{formatINR(c.minOrder)}</td>
                      <td className="px-4 py-3 capitalize">{c.department.replace('_', ' ')}</td>
                      <td className="px-4 py-3 text-right">
                        <button
                          type="button"
                          onClick={() =>
                            onUpdateCoupons(
                              coupons.map((x) => (x.code === c.code ? { ...x, active: !x.active } : x))
                            )
                          }
                          className={`rounded border px-2.5 py-1 text-[11px] font-semibold ${
                            c.active ? 'border-emerald-300 bg-emerald-50 text-emerald-800' : 'border-neutral-300 bg-neutral-100 text-neutral-700'
                          }`}
                        >
                          {c.active ? 'Active' : 'Inactive'}
                        </button>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}

          {section === 'customers' && (
            <div className="overflow-x-auto rounded-lg border border-[#231210]/10 bg-white">
              {customers.length === 0 ? (
                <div className="p-8 text-center text-xs text-[#6C5D57]">
                  No registered customer accounts yet in this session.
                </div>
              ) : (
                <table className="w-full text-left text-xs">
                  <thead className="bg-[#FAF7F2] font-semibold">
                    <tr>
                      <th className="px-4 py-3">Name</th>
                      <th className="px-4 py-3">Email</th>
                      <th className="px-4 py-3">Mobile</th>
                      <th className="px-4 py-3 text-right">Saved Addresses</th>
                    </tr>
                  </thead>
                  <tbody className="divide-y divide-[#231210]/10">
                    {customers.map((cu) => (
                      <tr key={cu.id}>
                        <td className="px-4 py-3 font-semibold">{cu.fullName}</td>
                        <td className="px-4 py-3">{cu.email}</td>
                        <td className="font-mono-tabular px-4 py-3">{cu.phone}</td>
                        <td className="font-mono-tabular px-4 py-3 text-right">{cu.addresses.length}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              )}
            </div>
          )}

          {section === 'site_settings' && (
            <div className="grid max-w-[820px] gap-6">
              <div className="rounded-lg border border-[#E5C883] bg-[#FAF7F2] p-5 text-xs text-[#4A3E39]">
                <strong className="text-[#4A0E1B]">Production PHP Server Configuration:</strong> Store brand details, showroom contact numbers, checkout payment details, and SEO settings are managed server-side in <code>admin/settings.php</code> on your InfinityFree PHP + MySQL hosting.
              </div>

              <div className="rounded-lg border border-[#231210]/10 bg-white p-6">
                <div className="mb-4 flex flex-wrap items-center justify-between gap-2 border-b border-[#ECE3D6] pb-3">
                  <div>
                    <h2 className="font-display text-xl font-semibold text-[#4A0E1B]">Brand, Division Contacts &amp; Store Controls</h2>
                    <p className="text-xs text-[#6C5D57]">
                      Manage showroom identity, Real Gold consultation contacts, Imitation online store contacts, and payment details in <code>admin/settings.php</code>.
                    </p>
                  </div>
                </div>

                {settingsSavedNotice && (
                  <div className="mb-4 rounded border border-emerald-200 bg-emerald-50 px-3 py-2 text-xs text-emerald-900">
                    {settingsSavedNotice}
                  </div>
                )}

                <div className="grid gap-4 text-xs sm:grid-cols-2">
                  <div className="rounded border border-[#ECE3D6] bg-[#FAF7F2] p-4">
                    <div className="font-semibold text-[#4A0E1B]">Real Gold Jewellery (Made to Order)</div>
                    <p className="mt-1 text-[#6C5D57]">Price on Request — enquiry &amp; consultation desk without public pricing or stock display.</p>
                  </div>
                  <div className="rounded border border-[#ECE3D6] bg-[#FAF7F2] p-4">
                    <div className="font-semibold text-[#4A0E1B]">Imitation Jewellery (Online Store)</div>
                    <p className="mt-1 text-[#6C5D57]">Fixed ₹ pricing, real-time inventory stock tracking, and verified online checkout.</p>
                  </div>
                  <div className="sm:col-span-2">
                    <button
                      type="button"
                      onClick={() =>
                        setSettingsSavedNotice(
                          'On your live InfinityFree website, open Admin → Site Settings (admin/settings.php) to update showroom contacts, payment details, SEO, and password settings.'
                        )
                      }
                      className="rounded bg-[#4A0E1B] px-5 py-2 font-semibold text-white hover:bg-[#320811]"
                    >
                      View Live Settings Path
                    </button>
                  </div>
                </div>
              </div>
            </div>
          )}
        </div>
      </main>
    </div>
  );
};
