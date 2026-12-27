import heroBrideImg from '../assets/images/hero_royal_bride_gold_1794636475662.jpg';
import adModelImg from '../assets/images/ad_3d_royal_model_1794636475540.jpg';
import necklaceImg from '../assets/images/product_gold_necklace_1794636476384.jpg';
import banglesImg from '../assets/images/product_gold_bangles_1794636476469.jpg';
import imitationSetImg from '../assets/images/product_imitation_set_1794636477133.jpg';
import earringsImg from '../assets/images/product_gold_earrings_1794636495184.jpg';
import ringImg from '../assets/images/product_gold_ring_1794636495236.jpg';
import chainImg from '../assets/images/product_gold_chain_1794636496835.jpg';

export type Department = 'original_gold' | 'imitation_gold';
export type GoldPurity = '18K' | '20K' | '22K' | '24K';

export interface JewelleryProduct {
  id: number;
  category: string;
  department: Department;
  name: string;
  sku: string;
  shortDescription: string;
  description: string;
  collection: 'bridal' | 'royal' | 'festive' | 'daily_wear' | 'party_wear' | 'limited_edition';
  price: number;
  compareAtPrice?: number;
  stockQty: number;
  designStyle?: string;
  keywords?: string;
  weightNotes?: string;
  isFeatured: boolean;
  isBestseller: boolean;
  isNewArrival: boolean;
  isActive: boolean;
  images: string[];
  videos?: string[];
  // Original Gold specs
  goldPurity?: GoldPurity;
  grossWeightGrams?: number;
  netGoldWeightGrams?: number;
  stoneWeightGrams?: number;
  makingCharges?: number;
  gstPercent: number;
  hallmarkHuid?: string;
  certificationInfo?: string;
  // Imitation Gold specs
  imitationMaterial?: string;
  platingType?: string;
  colour?: string;
  sizeInfo?: string;
  imitationWeightGrams?: number;
  stoneDetails?: string;
  careInstructions?: string;
  returnPolicy: string;
}

export type EnquiryStatus = 'new' | 'contacted' | 'quoted' | 'confirmed' | 'completed' | 'closed';

export interface DesignEnquiry {
  id: number;
  enquiryNumber: string;
  productId: number;
  productName: string;
  sku: string;
  customerName: string;
  contactNumber: string;
  email?: string;
  preferredPurity?: string;
  approxWeight?: string;
  customizationNotes?: string;
  message?: string;
  status: EnquiryStatus;
  adminNotes?: string;
  createdAt: string;
}

export interface CategoryItem {
  id: number;
  name: string;
  slug: string;
  department: Department | 'both';
  image: string;
  description: string;
}

export interface GoldRate {
  purity: GoldPurity;
  ratePerGram: number;
  effectiveAt: string;
}

export interface CouponItem {
  code: string;
  description: string;
  type: 'percentage' | 'fixed';
  value: number;
  minOrder: number;
  maxDiscount?: number;
  department: 'all' | Department;
  active: boolean;
}

export interface OrderRecord {
  id: number;
  orderNumber: string;
  customerId?: number | null;
  customerName: string;
  customerEmail: string;
  customerPhone: string;
  shippingAddress: string;
  city: string;
  state: string;
  pincode: string;
  items: {
    name: string;
    sku: string;
    department: Department;
    unitPrice: number;
    quantity: number;
    lineTotal: number;
  }[];
  subtotal: number;
  discount: number;
  tax: number;
  shipping: number;
  total: number;
  paymentMethod: 'cod' | 'bank_upi';
  paymentStatus: 'pending' | 'verification_pending' | 'verified' | 'failed';
  orderStatus: 'pending' | 'confirmed' | 'processing' | 'shipped' | 'delivered' | 'cancelled' | 'returned';
  transactionReference?: string;
  createdAt: string;
}

export interface ReviewItem {
  id: number;
  productId: number;
  reviewerName: string;
  rating: number;
  title: string;
  comment: string;
  date: string;
}

export const CAMPAIGN_IMAGES = {
  heroBride: heroBrideImg,
  ad3dModel: adModelImg,
  necklace: necklaceImg,
  bangles: banglesImg,
  imitationSet: imitationSetImg,
  earrings: earringsImg,
  ring: ringImg,
  chain: chainImg,
};

export const INITIAL_GOLD_RATES: GoldRate[] = [
  { purity: '24K', ratePerGram: 7840, effectiveAt: '14 Nov 2026, 10:00 AM' },
  { purity: '22K', ratePerGram: 7190, effectiveAt: '14 Nov 2026, 10:00 AM' },
  { purity: '20K', ratePerGram: 6540, effectiveAt: '14 Nov 2026, 10:00 AM' },
  { purity: '18K', ratePerGram: 5880, effectiveAt: '14 Nov 2026, 10:00 AM' },
];

export const CATEGORIES: CategoryItem[] = [
  { id: 1, name: 'Gold Necklaces', slug: 'gold-necklaces', department: 'original_gold', image: necklaceImg, description: 'Heirloom 22K Kundan, Polki & temple chokers.' },
  { id: 2, name: 'Gold Earrings', slug: 'gold-earrings', department: 'original_gold', image: earringsImg, description: 'Hand-carved jhumkas, chandbalis & studs.' },
  { id: 3, name: 'Gold Rings', slug: 'gold-rings', department: 'original_gold', image: ringImg, description: 'Statement Polki cocktail rings & 18K bands.' },
  { id: 4, name: 'Gold Bangles', slug: 'gold-bangles', department: 'original_gold', image: banglesImg, description: 'Traditional Nakshi temple kadas.' },
  { id: 5, name: 'Bridal Jewellery', slug: 'bridal-jewellery', department: 'both', image: heroBrideImg, description: 'Grand wedding suites across both departments.' },
  { id: 6, name: 'Gold Chains', slug: 'gold-chains', department: 'original_gold', image: chainImg, description: 'Hand-braided 22K rope chains & pendants.' },
  { id: 7, name: 'Traditional Jewellery', slug: 'traditional-jewellery', department: 'both', image: banglesImg, description: 'Cultural Nakshi, Kemp & Rajputana motifs.' },
  { id: 8, name: 'Imitation Jewellery', slug: 'imitation-jewellery', department: 'imitation_gold', image: imitationSetImg, description: '24K-finish Kemp, AD & Jadau ensembles.' },
  { id: 9, name: 'Party Wear Jewellery', slug: 'party-wear-jewellery', department: 'imitation_gold', image: ringImg, description: 'Lightweight cocktail chokers & chandbalis.' },
];

export const INITIAL_PRODUCTS: JewelleryProduct[] = [
  {
    id: 1,
    category: 'Gold Necklaces',
    department: 'original_gold',
    name: 'Rajwada Kundan Emerald Bridal Choker',
    sku: 'RM-OG-1001',
    shortDescription: 'Handcrafted 22K royal gold choker set with uncut polki and carved emerald drops.',
    description: 'Sculpted over 140 artisan hours in our Jaipur atelier, the Rajwada Choker pairs 22K yellow gold filigree with lustrous Zambian emerald beads and hand-set polki accents.',
    collection: 'bridal',
    price: 485000,
    compareAtPrice: 512000,
    stockQty: 3,
    isFeatured: true,
    isBestseller: true,
    isNewArrival: false,
    isActive: true,
    images: [necklaceImg, heroBrideImg],
    goldPurity: '22K',
    grossWeightGrams: 68.4,
    netGoldWeightGrams: 56.2,
    stoneWeightGrams: 12.2,
    makingCharges: 62000,
    gstPercent: 3,
    hallmarkHuid: 'Pending Showroom Assay Entry',
    certificationInfo: 'In-house purity assay certificate enclosed upon insured dispatch.',
    returnPolicy: '15-day insured inspection & lifetime net gold buyback guarantee.',
  },
  {
    id: 2,
    category: 'Gold Bangles',
    department: 'original_gold',
    name: 'Maharani Nakshi Temple Kada Pair',
    sku: 'RM-OG-1002',
    shortDescription: 'Deeply embossed 22K temple gold bangles featuring lotus and peacock motifs.',
    description: 'A matched pair of heritage 22K temple kadas finished with antique geru patina and screw-lock clasps for heirloom security.',
    collection: 'royal',
    price: 318000,
    stockQty: 5,
    isFeatured: true,
    isBestseller: true,
    isNewArrival: true,
    isActive: true,
    images: [banglesImg],
    goldPurity: '22K',
    grossWeightGrams: 41.8,
    netGoldWeightGrams: 41.8,
    stoneWeightGrams: 0,
    makingCharges: 34500,
    gstPercent: 3,
    hallmarkHuid: 'Pending Showroom Assay Entry',
    certificationInfo: 'Showroom weight & karat assay card enclosed.',
    returnPolicy: '15-day exchange & 100% net gold weight buyback.',
  },
  {
    id: 3,
    category: 'Gold Earrings',
    department: 'original_gold',
    name: 'Surya Ruby & Pearl Gold Jhumkas',
    sku: 'RM-OG-1003',
    shortDescription: 'Classic 22K dome jhumkas crowned with synthetic rubies and freshwater pearl drops.',
    description: 'Delicate granulation work frames radiant crimson accents and hand-strung pearl drops in warm 22K gold.',
    collection: 'festive',
    price: 142500,
    compareAtPrice: 151000,
    stockQty: 6,
    isFeatured: true,
    isBestseller: false,
    isNewArrival: true,
    isActive: true,
    images: [earringsImg],
    goldPurity: '22K',
    grossWeightGrams: 18.65,
    netGoldWeightGrams: 16.9,
    stoneWeightGrams: 1.75,
    makingCharges: 17800,
    gstPercent: 3,
    hallmarkHuid: 'Pending Showroom Assay Entry',
    certificationInfo: 'Assay specification sheet provided on purchase.',
    returnPolicy: '15-day unworn exchange with intact security tag.',
  },
  {
    id: 4,
    category: 'Gold Rings',
    department: 'original_gold',
    name: 'Noor Polki Statement Cocktail Ring',
    sku: 'RM-OG-1004',
    shortDescription: 'Regal 18K gold cocktail ring encrusted with table-cut polki and ruby border.',
    description: 'Designed to anchor festive and reception ensembles, the Noor ring balances bold architectural presence with an ergonomic comfort-fit shank.',
    collection: 'royal',
    price: 96400,
    stockQty: 4,
    isFeatured: true,
    isBestseller: true,
    isNewArrival: false,
    isActive: true,
    images: [ringImg],
    goldPurity: '18K',
    grossWeightGrams: 12.4,
    netGoldWeightGrams: 9.85,
    stoneWeightGrams: 2.55,
    makingCharges: 14200,
    gstPercent: 3,
    hallmarkHuid: 'Pending Showroom Assay Entry',
    certificationInfo: 'Jeweller purity card included.',
    returnPolicy: '15-day complimentary ring resizing or exchange.',
  },
  {
    id: 5,
    category: 'Gold Chains',
    department: 'original_gold',
    name: 'Vanshi Heritage Rope Chain & Temple Pendant',
    sku: 'RM-OG-1005',
    shortDescription: 'Hand-braided 22K gold rope chain paired with a detachable Nakshi temple pendant.',
    description: 'Versatile daily-to-festive 22K gold chain crafted with reinforced box-clasp locking and removable temple medallion.',
    collection: 'daily_wear',
    price: 228000,
    stockQty: 4,
    isFeatured: false,
    isBestseller: true,
    isNewArrival: true,
    isActive: true,
    images: [chainImg],
    goldPurity: '22K',
    grossWeightGrams: 29.5,
    netGoldWeightGrams: 28.4,
    stoneWeightGrams: 1.1,
    makingCharges: 22400,
    gstPercent: 3,
    hallmarkHuid: 'Pending Showroom Assay Entry',
    certificationInfo: 'Assay report & weight certificate enclosed.',
    returnPolicy: '15-day exchange & lifetime maintenance polish.',
  },
  {
    id: 6,
    category: 'Imitation Jewellery',
    department: 'imitation_gold',
    name: 'Kaveri Kemp & AD Royal Bridal Set',
    sku: 'RM-IM-2001',
    shortDescription: '24K matte-gold micro-plated Kemp necklace with matching pearl-drop chandbalis.',
    description: 'Crafted on a skin-safe brass alloy core with high-micron matte antique gold plating, hand-set Kemp stones, and brilliant cubic zirconia.',
    collection: 'bridal',
    price: 6850,
    compareAtPrice: 8400,
    stockQty: 18,
    isFeatured: true,
    isBestseller: true,
    isNewArrival: true,
    isActive: true,
    images: [imitationSetImg],
    gstPercent: 3,
    imitationMaterial: 'Jeweller-grade Copper-Brass Alloy (Nickel-Free)',
    platingType: '24K Matte Antique Gold Micro-Plating',
    colour: 'Antique Champagne Gold / Ruby Kemp',
    sizeInfo: 'Adjustable Dori (16–22 in) + 6.5 cm Earrings',
    imitationWeightGrams: 142,
    stoneDetails: 'Hand-cut Kemp Spinel, AAA Cubic Zirconia, Shell Pearls',
    careInstructions: 'Store flat in the velvet pouch away from perfume, hairspray, and moisture. Wipe gently with a dry microfibre cloth.',
    returnPolicy: '7-day unused return or size replacement.',
  },
  {
    id: 7,
    category: 'Party Wear Jewellery',
    department: 'imitation_gold',
    name: 'Zoya Polki Finish Party Choker Suite',
    sku: 'RM-IM-2002',
    shortDescription: 'Lightweight champagne-gold plated choker with mirror-polki stones and studs.',
    description: 'Engineered for destination sangeets and cocktail evenings, offering royal visual scale without heavy neck strain.',
    collection: 'party_wear',
    price: 4490,
    compareAtPrice: 5600,
    stockQty: 24,
    isFeatured: true,
    isBestseller: false,
    isNewArrival: true,
    isActive: true,
    images: [necklaceImg],
    gstPercent: 3,
    imitationMaterial: 'Lead-Free Brass Base',
    platingType: '22K Champagne Gold Electro-Plating with Anti-Tarnish Coat',
    colour: 'Warm Champagne Gold',
    sizeInfo: 'Free Size Choker with Silk Tassel Tie',
    imitationWeightGrams: 88.5,
    stoneDetails: 'Faux Uncut Polki Glass & Hydro Emerald Beads',
    careInstructions: 'Keep away from water and aerosol sprays; store sealed in airtight pouch.',
    returnPolicy: '7-day easy return on unworn items.',
  },
  {
    id: 8,
    category: 'Traditional Jewellery',
    department: 'imitation_gold',
    name: 'Devika Matte Gold Temple Bangle Stack',
    sku: 'RM-IM-2003',
    shortDescription: 'Four-piece artisan Nakshi imitation bangle stack in heirloom temple matte finish.',
    description: 'Detailed relief work inspired by South Indian temple gold, finished with double-layer lacquer shield for extended lustre.',
    collection: 'festive',
    price: 3290,
    compareAtPrice: 3990,
    stockQty: 30,
    isFeatured: false,
    isBestseller: true,
    isNewArrival: false,
    isActive: true,
    images: [banglesImg],
    gstPercent: 3,
    imitationMaterial: 'Jeweller Brass Alloy',
    platingType: 'Double-Micron Temple Matte Gold Plating',
    colour: 'Heritage Antique Gold',
    sizeInfo: 'Sizes 2.4 / 2.6 / 2.8',
    imitationWeightGrams: 96,
    stoneDetails: 'Synthetic Ruby & Emerald Cabochons',
    careInstructions: 'Wipe dry after wear and avoid ultrasonic cleaners or harsh detergents.',
    returnPolicy: '7-day size exchange available.',
  },
];

export const INITIAL_COUPONS: CouponItem[] = [
  { code: 'ROYAL10', description: '10% off on Imitation Gold orders above ₹3,000', type: 'percentage', value: 10, minOrder: 3000, maxDiscount: 2500, department: 'imitation_gold', active: true },
  { code: 'UTSAV2500', description: 'Flat ₹2,500 privilege on Original Gold above ₹1,00,000', type: 'fixed', value: 2500, minOrder: 100000, department: 'original_gold', active: true },
];

export const INITIAL_ORDERS: OrderRecord[] = [
  {
    id: 101,
    orderNumber: 'RM-20261112-A84F',
    customerId: null,
    customerName: 'Ananya Rathore',
    customerEmail: 'ananya.r@example.com',
    customerPhone: '+91 98290 11234',
    shippingAddress: '18 Fateh Sagar Enclave',
    city: 'Udaipur',
    state: 'Rajasthan',
    pincode: '313001',
    items: [
      { name: 'Kaveri Kemp & AD Royal Bridal Set', sku: 'RM-IM-2001', department: 'imitation_gold', unitPrice: 6850, quantity: 2, lineTotal: 13700 },
    ],
    subtotal: 13700,
    discount: 1370,
    tax: 370,
    shipping: 250,
    total: 12950,
    paymentMethod: 'bank_upi',
    paymentStatus: 'verification_pending',
    orderStatus: 'pending',
    transactionReference: 'UTR431982047712',
    createdAt: '2026-11-12 14:22',
  },
  {
    id: 102,
    orderNumber: 'RM-20261110-C219',
    customerId: null,
    customerName: 'Meera Deshmukh',
    customerEmail: 'meera.d@example.com',
    customerPhone: '+91 98220 77410',
    shippingAddress: '404 Prabhat Road',
    city: 'Pune',
    state: 'Maharashtra',
    pincode: '411004',
    items: [
      { name: 'Noor Polki Statement Cocktail Ring', sku: 'RM-OG-1004', department: 'original_gold', unitPrice: 96400, quantity: 1, lineTotal: 96400 },
    ],
    subtotal: 96400,
    discount: 0,
    tax: 2892,
    shipping: 0,
    total: 99292,
    paymentMethod: 'cod',
    paymentStatus: 'verified',
    orderStatus: 'delivered',
    createdAt: '2026-11-10 11:05',
  },
];

export const INITIAL_REVIEWS: ReviewItem[] = [
  { id: 1, productId: 1, reviewerName: 'Vasundhara S.', rating: 5, title: 'Extraordinary Kundan detailing', comment: 'The emerald drops have remarkable depth and the clasp sits comfortably along the collarbone.', date: '08 Nov 2026' },
  { id: 2, productId: 6, reviewerName: 'Priyanka Nair', rating: 5, title: 'Indistinguishable from heirloom gold', comment: 'Wore the Kaveri Kemp set for a three-day destination wedding with zero tarnish.', date: '11 Nov 2026' },
];

export const TESTIMONIALS = [
  { name: 'Ananya Rathore', city: 'Udaipur', occasion: 'Royal Wedding Suite', quote: 'We chose our wedding choker in 22K gold and matching imitation sets for destination events—nobody could tell the craftsmanship apart.' },
  { name: 'Meera Deshmukh', city: 'Pune', occasion: 'Anniversary Gift', quote: 'The transparent gold weight and making-charge breakdown gave our family complete confidence before placing our order.' },
  { name: 'Kavita Subramanian', city: 'Chennai', occasion: 'Festive Temple Collection', quote: 'The Nakshi engraving on the temple kadas and the velvet travel packaging feel genuinely comparable to legacy flagship houses.' },
];

export function formatINR(value: number): string {
  return '₹' + value.toLocaleString('en-IN', { maximumFractionDigits: 0 });
}
