import React, { useEffect, useState } from 'react';
import { formatINR, JewelleryProduct, OrderRecord } from '../data/jewelleryData';
import { ProductCard } from './ProductCard';
import { ArrowLeft, Heart, KeyRound, LogOut, MapPin, Package, ShieldCheck, User } from 'lucide-react';

export type CustomerPortalTab = 'overview' | 'signin' | 'register' | 'reset' | 'wishlist' | 'orders';

export interface CustomerAddress {
  id: number;
  label: string;
  recipientName: string;
  phone: string;
  addressLine1: string;
  addressLine2: string;
  city: string;
  state: string;
  pincode: string;
  isDefault: boolean;
}

export interface CustomerAccount {
  id: number;
  fullName: string;
  email: string;
  phone: string;
  password: string;
  securityQuestion: string;
  securityAnswer: string;
  backupCode: string;
  addresses: CustomerAddress[];
}

interface Props {
  wishlistIds: number[];
  orders: OrderRecord[];
  products: JewelleryProduct[];
  initialTab?: CustomerPortalTab;
  currentCustomer: CustomerAccount | null;
  accounts: CustomerAccount[];
  onLogin: (account: CustomerAccount) => void;
  onRegister: (account: CustomerAccount) => void;
  onUpdateAccount: (updated: CustomerAccount) => void;
  onLogout: () => void;
  onAddToBag: (product: JewelleryProduct) => void;
  onToggleWishlist: (productId: number) => void;
  onOpenProduct: (product: JewelleryProduct) => void;
  onBackToShop: () => void;
}

export function generateBackupCode(): string {
  const alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
  const bytes = new Uint8Array(12);
  if (typeof window !== 'undefined' && window.crypto?.getRandomValues) {
    window.crypto.getRandomValues(bytes);
  } else {
    for (let i = 0; i < bytes.length; i += 1) {
      bytes[i] = Math.floor(Math.random() * 256);
    }
  }
  let raw = '';
  for (let i = 0; i < 12; i += 1) {
    raw += alphabet[bytes[i] % alphabet.length];
  }
  return `RM-${raw.slice(0, 4)}-${raw.slice(4, 8)}-${raw.slice(8, 12)}`;
}

function normalizePhoneTail(raw: string): string {
  const digits = raw.replace(/\D+/g, '');
  return digits.length >= 10 ? digits.slice(-10) : digits;
}

export const CustomerPortal: React.FC<Props> = ({
  wishlistIds,
  orders,
  products,
  initialTab = 'overview',
  currentCustomer,
  accounts,
  onLogin,
  onRegister,
  onUpdateAccount,
  onLogout,
  onAddToBag,
  onToggleWishlist,
  onOpenProduct,
  onBackToShop,
}) => {
  const [tab, setTab] = useState<CustomerPortalTab>(initialTab);
  const [statusMsg, setStatusMsg] = useState<{ type: 'success' | 'error'; text: string } | null>(null);
  const [oneTimeBackupCode, setOneTimeBackupCode] = useState<string | null>(null);

  // Sign In form
  const [loginEmail, setLoginEmail] = useState('');
  const [loginPassword, setLoginPassword] = useState('');

  // Register form
  const [regName, setRegName] = useState('');
  const [regEmail, setRegEmail] = useState('');
  const [regPhone, setRegPhone] = useState('');
  const [regPassword, setRegPassword] = useState('');
  const [regConfirmPassword, setRegConfirmPassword] = useState('');
  const [regQuestion, setRegQuestion] = useState('What is the name of your maternal grandmother?');
  const [regAnswer, setRegAnswer] = useState('');

  // Reset Password 2-Step flow
  const [resetStep, setResetStep] = useState<'verify' | 'new_password' | 'complete'>('verify');
  const [resetAccountId, setResetAccountId] = useState<number | null>(null);
  const [resetEmail, setResetEmail] = useState('');
  const [resetPhone, setResetPhone] = useState('');
  const [resetBackupCode, setResetBackupCode] = useState('');
  const [resetAnswer, setResetAnswer] = useState('');
  const [resetNewPw, setResetNewPw] = useState('');
  const [resetConfirmPw, setResetConfirmPw] = useState('');
  const [resetReplacementCode, setResetReplacementCode] = useState<string | null>(null);

  // Account Profile & Address forms
  const [editName, setEditName] = useState(currentCustomer?.fullName ?? '');
  const [editPhone, setEditPhone] = useState(currentCustomer?.phone ?? '');
  const [curPw, setCurPw] = useState('');
  const [newPw, setNewPw] = useState('');
  const [confirmNewPw, setConfirmNewPw] = useState('');

  const [editingAddrId, setEditingAddrId] = useState<number | null>(null);
  const [addrLabel, setAddrLabel] = useState('');
  const [addrRecipient, setAddrRecipient] = useState('');
  const [addrPhone, setAddrPhone] = useState('');
  const [addrLine1, setAddrLine1] = useState('');
  const [addrLine2, setAddrLine2] = useState('');
  const [addrCity, setAddrCity] = useState('');
  const [addrState, setAddrState] = useState('');
  const [addrPincode, setAddrPincode] = useState('');
  const [addrDefault, setAddrDefault] = useState(false);

  useEffect(() => {
    setTab(initialTab);
    setStatusMsg(null);
  }, [initialTab]);

  useEffect(() => {
    if (currentCustomer) {
      setEditName(currentCustomer.fullName);
      setEditPhone(currentCustomer.phone);
    }
  }, [currentCustomer]);

  const switchTab = (next: CustomerPortalTab) => {
    setStatusMsg(null);
    if (next !== 'reset') {
      setResetReplacementCode(null);
    }
    setTab(next);
  };

  const wishlistProducts = products.filter((p) => wishlistIds.includes(p.id));
  const customerOrders = currentCustomer
    ? orders.filter((o) => o.customerId === currentCustomer.id || o.customerEmail.toLowerCase() === currentCustomer.email.toLowerCase())
    : orders;

  const handleSignInSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    setStatusMsg(null);
    const emailNorm = loginEmail.trim().toLowerCase();
    const matched = accounts.find((a) => a.email.toLowerCase() === emailNorm && a.password === loginPassword);
    if (!matched) {
      setStatusMsg({ type: 'error', text: 'Invalid email address or password.' });
      return;
    }
    onLogin(matched);
    setLoginPassword('');
    setStatusMsg({ type: 'success', text: `Welcome back, ${matched.fullName}.` });
    setTab('overview');
  };

  const handleRegisterSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    setStatusMsg(null);
    const emailNorm = regEmail.trim().toLowerCase();
    const phoneDigits = regPhone.replace(/\D+/g, '');
    if (!regName.trim() || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(emailNorm) || phoneDigits.length < 8 || regPassword.length < 8 || !regAnswer.trim()) {
      setStatusMsg({
        type: 'error',
        text: 'Please enter a valid name, email, mobile number, 8+ character password, and security answer.',
      });
      return;
    }
    if (regPassword !== regConfirmPassword) {
      setStatusMsg({ type: 'error', text: 'Password and confirmation password do not match.' });
      return;
    }
    if (accounts.some((a) => a.email.toLowerCase() === emailNorm)) {
      setStatusMsg({ type: 'error', text: 'An account with this email address already exists.' });
      return;
    }

    const code = generateBackupCode();
    const created: CustomerAccount = {
      id: Date.now(),
      fullName: regName.trim(),
      email: emailNorm,
      phone: regPhone.trim(),
      password: regPassword,
      securityQuestion: regQuestion,
      securityAnswer: regAnswer.trim().toLowerCase(),
      backupCode: code,
      addresses: [],
    };
    onRegister(created);
    setOneTimeBackupCode(code);
    setRegPassword('');
    setRegConfirmPassword('');
    setRegAnswer('');
    setStatusMsg({
      type: 'success',
      text: `Welcome to RatnaMahal, ${created.fullName}. Save your Account Backup Code shown below in a safe place.`,
    });
    setTab('overview');
  };

  const handleResetStep1 = (e: React.FormEvent) => {
    e.preventDefault();
    setStatusMsg(null);
    const emailNorm = resetEmail.trim().toLowerCase();
    const phoneTail = normalizePhoneTail(resetPhone);
    const codeNorm = resetBackupCode.replace(/\s+/g, '').toUpperCase();

    const matched = accounts.find(
      (a) =>
        a.email.toLowerCase() === emailNorm &&
        normalizePhoneTail(a.phone) === phoneTail &&
        a.backupCode.toUpperCase() === codeNorm
    );

    if (!matched) {
      setStatusMsg({
        type: 'error',
        text: 'The details provided could not be verified. Please check your information and try again.',
      });
      return;
    }
    setResetAccountId(matched.id);
    setResetStep('new_password');
  };

  const handleResetStep2 = (e: React.FormEvent) => {
    e.preventDefault();
    setStatusMsg(null);
    const matched = accounts.find((a) => a.id === resetAccountId);
    if (!matched) {
      setResetStep('verify');
      setStatusMsg({ type: 'error', text: 'Your password reset session has expired. Please start again.' });
      return;
    }
    if (resetAnswer.trim().toLowerCase() !== matched.securityAnswer.toLowerCase()) {
      setStatusMsg({
        type: 'error',
        text: 'The details provided could not be verified. Please check your security answer and try again.',
      });
      return;
    }
    if (resetNewPw.length < 8 || resetNewPw !== resetConfirmPw) {
      setStatusMsg({
        type: 'error',
        text: 'Please ensure your new password is at least 8 characters and matches confirmation.',
      });
      return;
    }

    const nextCode = generateBackupCode();
    onUpdateAccount({
      ...matched,
      password: resetNewPw,
      backupCode: nextCode,
    });
    setResetReplacementCode(nextCode);
    setResetNewPw('');
    setResetConfirmPw('');
    setResetAnswer('');
    setResetBackupCode('');
    setResetStep('complete');
  };

  const handleSaveProfile = (e: React.FormEvent) => {
    e.preventDefault();
    if (!currentCustomer) return;
    if (!editName.trim() || editPhone.replace(/\D+/g, '').length < 8) {
      setStatusMsg({ type: 'error', text: 'Please enter a valid full name and mobile number.' });
      return;
    }
    onUpdateAccount({ ...currentCustomer, fullName: editName.trim(), phone: editPhone.trim() });
    setStatusMsg({ type: 'success', text: 'Profile details updated.' });
  };

  const handleChangePassword = (e: React.FormEvent) => {
    e.preventDefault();
    if (!currentCustomer) return;
    if (curPw !== currentCustomer.password) {
      setStatusMsg({ type: 'error', text: 'Your current password is incorrect.' });
      return;
    }
    if (newPw.length < 8 || newPw !== confirmNewPw) {
      setStatusMsg({ type: 'error', text: 'New password must be at least 8 characters and match confirmation.' });
      return;
    }
    onUpdateAccount({ ...currentCustomer, password: newPw });
    setCurPw('');
    setNewPw('');
    setConfirmNewPw('');
    setStatusMsg({ type: 'success', text: 'Password updated successfully.' });
  };

  const handleRegenerateCode = () => {
    if (!currentCustomer) return;
    const next = generateBackupCode();
    onUpdateAccount({ ...currentCustomer, backupCode: next });
    setOneTimeBackupCode(next);
    setStatusMsg({ type: 'success', text: 'A new Account Backup Code has been created. Please store it safely.' });
  };

  const resetAddressForm = () => {
    setEditingAddrId(null);
    setAddrLabel('');
    setAddrRecipient('');
    setAddrPhone('');
    setAddrLine1('');
    setAddrLine2('');
    setAddrCity('');
    setAddrState('');
    setAddrPincode('');
    setAddrDefault(false);
  };

  const handleSaveAddress = (e: React.FormEvent) => {
    e.preventDefault();
    if (!currentCustomer) return;
    if (!/^[0-9]{6}$/.test(addrPincode.trim())) {
      setStatusMsg({ type: 'error', text: 'Please enter a valid 6-digit PIN code.' });
      return;
    }
    let nextAddresses = [...currentCustomer.addresses];
    if (editingAddrId !== null) {
      nextAddresses = nextAddresses.map((a) =>
        a.id === editingAddrId
          ? {
              ...a,
              label: addrLabel.trim() || 'Home',
              recipientName: addrRecipient.trim(),
              phone: addrPhone.trim(),
              addressLine1: addrLine1.trim(),
              addressLine2: addrLine2.trim(),
              city: addrCity.trim(),
              state: addrState.trim(),
              pincode: addrPincode.trim(),
            }
          : a
      );
      setStatusMsg({ type: 'success', text: 'Delivery address updated.' });
    } else {
      const makeDefault = addrDefault || nextAddresses.length === 0;
      if (makeDefault) {
        nextAddresses = nextAddresses.map((a) => ({ ...a, isDefault: false }));
      }
      nextAddresses.unshift({
        id: Date.now(),
        label: addrLabel.trim() || 'Home',
        recipientName: addrRecipient.trim(),
        phone: addrPhone.trim(),
        addressLine1: addrLine1.trim(),
        addressLine2: addrLine2.trim(),
        city: addrCity.trim(),
        state: addrState.trim(),
        pincode: addrPincode.trim(),
        isDefault: makeDefault,
      });
      setStatusMsg({ type: 'success', text: 'Delivery address saved.' });
    }
    onUpdateAccount({ ...currentCustomer, addresses: nextAddresses });
    resetAddressForm();
  };

  const activeResetAccount = accounts.find((a) => a.id === resetAccountId);

  return (
    <section className="mx-auto max-w-[1100px] px-6 py-12">
      <div className="mb-8 flex flex-wrap items-center justify-between gap-4 border-b border-[#231410]/10 pb-6">
        <div>
          <p className="text-xs font-medium tracking-[0.12em] uppercase text-[#4A0E1B]">
            Customer Care &amp; Profile
          </p>
          <h1 className="font-display text-4xl font-semibold text-[#231410]">
            {currentCustomer ? `Welcome, ${currentCustomer.fullName}` : 'Customer Account, Sign In & Wishlist'}
          </h1>
          <p className="mt-1 text-xs text-[#665852]">
            Manage your RatnaMahal account, delivery addresses, wishlist, and insured order history.
          </p>
        </div>
        <div className="flex flex-wrap items-center gap-2.5">
          {currentCustomer && (
            <button
              type="button"
              onClick={() => {
                onLogout();
                setOneTimeBackupCode(null);
                setStatusMsg({ type: 'success', text: 'You have signed out safely.' });
                setTab('signin');
              }}
              className="inline-flex items-center gap-1.5 rounded bg-[#4A0E1B] px-4 py-2 text-xs font-semibold text-white hover:bg-[#320811]"
            >
              <LogOut className="h-3.5 w-3.5" />
              Sign Out
            </button>
          )}
          <button
            type="button"
            onClick={onBackToShop}
            className="inline-flex items-center gap-2 rounded border border-[#4A0E1B]/40 px-4 py-2 text-xs font-semibold text-[#4A0E1B] hover:bg-[#4A0E1B] hover:text-white"
          >
            <ArrowLeft className="h-3.5 w-3.5" />
            Back to Catalog
          </button>
        </div>
      </div>

      {statusMsg && (
        <div
          className={`mb-6 rounded-lg border px-4 py-3 text-sm ${
            statusMsg.type === 'error'
              ? 'border-red-300 bg-red-50 text-red-900'
              : 'border-emerald-300 bg-emerald-50 text-emerald-900'
          }`}
        >
          {statusMsg.text}
        </div>
      )}

      {oneTimeBackupCode && currentCustomer && (
        <div className="mb-6 rounded-lg border-2 border-[#C89B3C] bg-[#FFFDF9] p-4 text-sm text-[#231410]">
          <div className="font-semibold text-[#4A0E1B]">
            Your Account Backup Code (Shown Once):{' '}
            <span className="font-mono-tabular ml-2 text-base font-bold tracking-wider">{oneTimeBackupCode}</span>
          </div>
          <p className="mt-1 text-xs text-[#665852]">
            Save this Backup Code in a secure place. You will need it if you ever reset a forgotten password.
          </p>
        </div>
      )}

      <div className="mb-6 flex flex-wrap gap-2">
        {(currentCustomer
          ? [
              { id: 'overview' as const, label: 'My Profile & Addresses', icon: User },
              { id: 'wishlist' as const, label: `Saved Wishlist (${wishlistProducts.length})`, icon: Heart },
              { id: 'orders' as const, label: `Order History (${customerOrders.length})`, icon: Package },
            ]
          : [
              { id: 'signin' as const, label: 'Sign In', icon: ShieldCheck },
              { id: 'register' as const, label: 'Create Account', icon: User },
              { id: 'reset' as const, label: 'Reset Password', icon: KeyRound },
              { id: 'wishlist' as const, label: `Saved Wishlist (${wishlistProducts.length})`, icon: Heart },
              { id: 'orders' as const, label: `Orders (${orders.length})`, icon: Package },
            ]
        ).map((item) => {
          const Icon = item.icon;
          const active = tab === item.id || (!currentCustomer && tab === 'overview' && item.id === 'signin');
          return (
            <button
              key={item.id}
              type="button"
              onClick={() => switchTab(item.id)}
              className={`inline-flex items-center gap-2 rounded px-4 py-2.5 text-xs font-semibold whitespace-nowrap transition-colors ${
                active
                  ? 'bg-[#4A0E1B] text-white'
                  : 'border border-[#231410]/15 bg-white text-[#231410] hover:bg-[#F3ECE1]'
              }`}
            >
              <Icon className="h-3.5 w-3.5" />
              {item.label}
            </button>
          );
        })}
      </div>

      {/* Signed-Out: Sign In Form */}
      {!currentCustomer && (tab === 'signin' || tab === 'overview') && (
        <div className="mx-auto max-w-[460px] rounded-xl border border-[#C89B3C]/60 bg-white p-8">
          <h2 className="font-display text-3xl font-semibold text-[#231410]">Customer Sign In</h2>
          <p className="mt-1 mb-6 text-sm text-[#665852]">
            Access your saved wishlist, addresses, and insured order history.
          </p>
          <form onSubmit={handleSignInSubmit} className="grid gap-4">
            <div>
              <label className="mb-1 block text-xs font-medium text-[#231410]">Email Address</label>
              <input
                type="email"
                required
                value={loginEmail}
                onChange={(e) => setLoginEmail(e.target.value)}
                placeholder="you@example.com"
                className="w-full rounded border border-[#231410]/20 px-3.5 py-2.5 text-sm"
              />
            </div>
            <div>
              <label className="mb-1 block text-xs font-medium text-[#231410]">Password</label>
              <input
                type="password"
                required
                value={loginPassword}
                onChange={(e) => setLoginPassword(e.target.value)}
                placeholder="Enter your password"
                className="w-full rounded border border-[#231410]/20 px-3.5 py-2.5 text-sm"
              />
            </div>
            <button
              type="submit"
              className="w-full rounded bg-[#4A0E1B] py-2.5 text-sm font-semibold text-white transition-colors hover:bg-[#320811]"
            >
              Sign In
            </button>
          </form>
          <div className="mt-5 flex items-center justify-between text-xs">
            <button
              type="button"
              onClick={() => {
                setResetStep('verify');
                switchTab('reset');
              }}
              className="font-medium text-[#4A0E1B] hover:underline"
            >
              Forgot Password?
            </button>
            <button
              type="button"
              onClick={() => switchTab('register')}
              className="font-semibold text-[#4A0E1B] hover:underline"
            >
              Create Account
            </button>
          </div>
        </div>
      )}

      {/* Signed-Out: Create Account Form */}
      {!currentCustomer && tab === 'register' && (
        <div className="mx-auto max-w-[540px] rounded-xl border border-[#C89B3C]/60 bg-white p-8">
          <h2 className="font-display text-3xl font-semibold text-[#231410]">Create Your Account</h2>
          <p className="mt-1 mb-6 text-sm text-[#665852]">
            Create your RatnaMahal account to track orders, save delivery addresses, and curate your wishlist.
          </p>
          <form onSubmit={handleRegisterSubmit} className="grid gap-4">
            <div>
              <label className="mb-1 block text-xs font-medium text-[#231410]">Full Name</label>
              <input
                type="text"
                required
                value={regName}
                onChange={(e) => setRegName(e.target.value)}
                className="w-full rounded border border-[#231410]/20 px-3.5 py-2.5 text-sm"
              />
            </div>
            <div className="grid gap-3 sm:grid-cols-2">
              <div>
                <label className="mb-1 block text-xs font-medium text-[#231410]">Email Address</label>
                <input
                  type="email"
                  required
                  value={regEmail}
                  onChange={(e) => setRegEmail(e.target.value)}
                  className="w-full rounded border border-[#231410]/20 px-3.5 py-2.5 text-sm"
                />
              </div>
              <div>
                <label className="mb-1 block text-xs font-medium text-[#231410]">Mobile Number</label>
                <input
                  type="text"
                  required
                  value={regPhone}
                  onChange={(e) => setRegPhone(e.target.value)}
                  className="w-full rounded border border-[#231410]/20 px-3.5 py-2.5 text-sm"
                />
              </div>
            </div>
            <div className="grid gap-3 sm:grid-cols-2">
              <div>
                <label className="mb-1 block text-xs font-medium text-[#231410]">Password (min 8 chars)</label>
                <input
                  type="password"
                  required
                  minLength={8}
                  value={regPassword}
                  onChange={(e) => setRegPassword(e.target.value)}
                  className="w-full rounded border border-[#231410]/20 px-3.5 py-2.5 text-sm"
                />
              </div>
              <div>
                <label className="mb-1 block text-xs font-medium text-[#231410]">Confirm Password</label>
                <input
                  type="password"
                  required
                  minLength={8}
                  value={regConfirmPassword}
                  onChange={(e) => setRegConfirmPassword(e.target.value)}
                  className="w-full rounded border border-[#231410]/20 px-3.5 py-2.5 text-sm"
                />
              </div>
            </div>
            <div>
              <label className="mb-1 block text-xs font-medium text-[#231410]">Security Verification Question</label>
              <select
                value={regQuestion}
                onChange={(e) => setRegQuestion(e.target.value)}
                className="w-full rounded border border-[#231410]/20 bg-white px-3.5 py-2.5 text-sm"
              >
                <option value="What is the name of your maternal grandmother?">
                  What is the name of your maternal grandmother?
                </option>
                <option value="In which city were you born?">In which city were you born?</option>
                <option value="What was the name of your first school?">What was the name of your first school?</option>
              </select>
            </div>
            <div>
              <label className="mb-1 block text-xs font-medium text-[#231410]">Security Answer</label>
              <input
                type="text"
                required
                value={regAnswer}
                onChange={(e) => setRegAnswer(e.target.value)}
                className="w-full rounded border border-[#231410]/20 px-3.5 py-2.5 text-sm"
              />
            </div>
            <button
              type="submit"
              className="w-full rounded bg-[#4A0E1B] py-2.5 text-sm font-semibold text-white transition-colors hover:bg-[#320811]"
            >
              Create Account
            </button>
          </form>
          <p className="mt-4 text-center text-xs text-[#665852]">
            Already registered?{' '}
            <button type="button" onClick={() => switchTab('signin')} className="font-semibold text-[#4A0E1B] hover:underline">
              Sign In
            </button>
          </p>
        </div>
      )}

      {/* Signed-Out: Reset Password Flow */}
      {!currentCustomer && tab === 'reset' && (
        <div className="mx-auto max-w-[520px] rounded-xl border border-[#C89B3C]/60 bg-white p-8">
          {resetStep === 'complete' ? (
            <div>
              <h2 className="font-display text-3xl font-semibold text-[#4A0E1B]">Password Updated</h2>
              {resetReplacementCode ? (
                <>
                  <p className="mt-2 mb-5 text-sm text-[#4A3E39]">
                    Your password has been updated. Write down or store your new Account Backup Code below—it is shown only once and is required if you need to reset your password again.
                  </p>
                  <div className="mb-5 rounded-lg border-2 border-[#C89B3C] bg-[#FAF7F2] p-5 text-center">
                    <div className="mb-1 text-xs font-medium tracking-wider uppercase text-[#665852]">
                      Your New Account Backup Code
                    </div>
                    <div className="font-mono-tabular text-xl font-bold tracking-widest text-[#231410]">
                      {resetReplacementCode}
                    </div>
                  </div>
                  <button
                    type="button"
                    onClick={() => {
                      setResetReplacementCode(null);
                      setResetStep('verify');
                      switchTab('signin');
                    }}
                    className="w-full rounded bg-[#4A0E1B] py-2.5 text-sm font-semibold text-white hover:bg-[#320811]"
                  >
                    I Have Saved My Code — Sign In
                  </button>
                </>
              ) : (
                <button
                  type="button"
                  onClick={() => {
                    setResetStep('verify');
                    switchTab('signin');
                  }}
                  className="mt-4 w-full rounded bg-[#4A0E1B] py-2.5 text-sm font-semibold text-white"
                >
                  Go to Sign In
                </button>
              )}
            </div>
          ) : resetStep === 'new_password' && activeResetAccount ? (
            <div>
              <h2 className="font-display text-3xl font-semibold text-[#231410]">Set a New Password</h2>
              <p className="mt-1 mb-5 text-sm text-[#665852]">
                Answer your security question below and choose a new password.
              </p>
              <form onSubmit={handleResetStep2} className="grid gap-4">
                <div className="rounded-lg bg-[#F3ECE1] p-3.5 text-xs text-[#231410]">
                  <strong>Security Question:</strong>
                  <div className="mt-1">{activeResetAccount.securityQuestion}</div>
                </div>
                <div>
                  <label className="mb-1 block text-xs font-medium text-[#231410]">Security Answer</label>
                  <input
                    type="text"
                    required
                    value={resetAnswer}
                    onChange={(e) => setResetAnswer(e.target.value)}
                    placeholder="Enter your answer"
                    className="w-full rounded border border-[#231410]/20 px-3.5 py-2.5 text-sm"
                  />
                </div>
                <div>
                  <label className="mb-1 block text-xs font-medium text-[#231410]">New Password (minimum 8 characters)</label>
                  <input
                    type="password"
                    required
                    minLength={8}
                    value={resetNewPw}
                    onChange={(e) => setResetNewPw(e.target.value)}
                    placeholder="New password"
                    className="w-full rounded border border-[#231410]/20 px-3.5 py-2.5 text-sm"
                  />
                </div>
                <div>
                  <label className="mb-1 block text-xs font-medium text-[#231410]">Confirm New Password</label>
                  <input
                    type="password"
                    required
                    minLength={8}
                    value={resetConfirmPw}
                    onChange={(e) => setResetConfirmPw(e.target.value)}
                    placeholder="Re-enter new password"
                    className="w-full rounded border border-[#231410]/20 px-3.5 py-2.5 text-sm"
                  />
                </div>
                <button type="submit" className="w-full rounded bg-[#4A0E1B] py-2.5 text-sm font-semibold text-white hover:bg-[#320811]">
                  Update Password
                </button>
              </form>
              <button
                type="button"
                onClick={() => {
                  setResetStep('verify');
                  setResetAccountId(null);
                }}
                className="mt-4 block w-full text-center text-xs text-[#665852] underline"
              >
                Start Over
              </button>
            </div>
          ) : (
            <div>
              <h2 className="font-display text-3xl font-semibold text-[#231410]">Reset Your Password</h2>
              <p className="mt-1 mb-5 text-sm text-[#665852]">
                Enter your registered email address, mobile number, and saved Account Backup Code to verify your account.
              </p>
              <form onSubmit={handleResetStep1} className="grid gap-4">
                <div>
                  <label className="mb-1 block text-xs font-medium text-[#231410]">Registered Email Address</label>
                  <input
                    type="email"
                    required
                    value={resetEmail}
                    onChange={(e) => setResetEmail(e.target.value)}
                    placeholder="you@example.com"
                    className="w-full rounded border border-[#231410]/20 px-3.5 py-2.5 text-sm"
                  />
                </div>
                <div>
                  <label className="mb-1 block text-xs font-medium text-[#231410]">Registered Mobile Number</label>
                  <input
                    type="text"
                    required
                    value={resetPhone}
                    onChange={(e) => setResetPhone(e.target.value)}
                    placeholder="10-digit mobile number"
                    className="w-full rounded border border-[#231410]/20 px-3.5 py-2.5 text-sm"
                  />
                </div>
                <div>
                  <label className="mb-1 block text-xs font-medium text-[#231410]">Account Backup Code</label>
                  <input
                    type="text"
                    required
                    value={resetBackupCode}
                    onChange={(e) => setResetBackupCode(e.target.value)}
                    placeholder="RM-XXXX-XXXX-XXXX"
                    className="font-mono-tabular w-full rounded border border-[#231410]/20 px-3.5 py-2.5 text-sm"
                  />
                </div>
                <button type="submit" className="w-full rounded bg-[#4A0E1B] py-2.5 text-sm font-semibold text-white hover:bg-[#320811]">
                  Continue
                </button>
              </form>
              <p className="mt-4 text-center text-xs text-[#665852]">
                Remembered your password?{' '}
                <button type="button" onClick={() => switchTab('signin')} className="font-semibold text-[#4A0E1B] hover:underline">
                  Back to Sign In
                </button>
              </p>
            </div>
          )}
        </div>
      )}

      {/* Signed-In: Profile & Addresses */}
      {currentCustomer && tab === 'overview' && (
        <div className="grid gap-6 lg:grid-cols-2">
          <div className="rounded-xl border border-[#231410]/10 bg-white p-6">
            <h2 className="font-display mb-4 text-2xl font-semibold text-[#231410]">Edit Profile</h2>
            <form onSubmit={handleSaveProfile} className="grid gap-3">
              <div>
                <label className="mb-1 block text-xs font-medium">Full Name</label>
                <input
                  type="text"
                  required
                  value={editName}
                  onChange={(e) => setEditName(e.target.value)}
                  className="w-full rounded border border-[#231410]/20 px-3 py-2 text-sm"
                />
              </div>
              <div>
                <label className="mb-1 block text-xs font-medium">Email Address</label>
                <input
                  type="email"
                  disabled
                  value={currentCustomer.email}
                  className="w-full rounded border border-[#231410]/15 bg-[#F3ECE1] px-3 py-2 text-sm text-[#665852]"
                />
              </div>
              <div>
                <label className="mb-1 block text-xs font-medium">Mobile Number</label>
                <input
                  type="text"
                  required
                  value={editPhone}
                  onChange={(e) => setEditPhone(e.target.value)}
                  className="w-full rounded border border-[#231410]/20 px-3 py-2 text-sm"
                />
              </div>
              <button type="submit" className="w-fit rounded bg-[#4A0E1B] px-5 py-2 text-xs font-semibold text-white hover:bg-[#320811]">
                Save Profile
              </button>
            </form>

            <h3 className="font-display mt-7 mb-3 text-2xl font-semibold text-[#231410]">Change Password</h3>
            <form onSubmit={handleChangePassword} className="grid gap-3">
              <input
                type="password"
                required
                value={curPw}
                onChange={(e) => setCurPw(e.target.value)}
                placeholder="Current Password"
                className="w-full rounded border border-[#231410]/20 px-3 py-2 text-sm"
              />
              <input
                type="password"
                required
                minLength={8}
                value={newPw}
                onChange={(e) => setNewPw(e.target.value)}
                placeholder="New Password (min 8 chars)"
                className="w-full rounded border border-[#231410]/20 px-3 py-2 text-sm"
              />
              <input
                type="password"
                required
                minLength={8}
                value={confirmNewPw}
                onChange={(e) => setConfirmNewPw(e.target.value)}
                placeholder="Confirm New Password"
                className="w-full rounded border border-[#231410]/20 px-3 py-2 text-sm"
              />
              <button type="submit" className="w-fit rounded border border-[#4A0E1B]/40 px-5 py-2 text-xs font-semibold text-[#4A0E1B] hover:bg-[#F7EFE0]">
                Update Password
              </button>
            </form>

            <div className="mt-7 border-t border-[#231410]/10 pt-5">
              <h4 className="font-display text-xl font-semibold text-[#231410]">Account Backup Code</h4>
              <p className="mt-1 mb-3 text-xs text-[#665852]">Need a fresh Backup Code? Create a new one below and store it safely.</p>
              <button
                type="button"
                onClick={handleRegenerateCode}
                className="rounded border border-[#C89B3C] px-4 py-2 text-xs font-semibold text-[#4A0E1B] hover:bg-[#F7EFE0]"
              >
                Create New Backup Code
              </button>
            </div>
          </div>

          <div className="rounded-xl border border-[#231410]/10 bg-white p-6">
            <h2 className="font-display mb-4 flex items-center gap-2 text-2xl font-semibold text-[#231410]">
              <MapPin className="h-5 w-5 text-[#4A0E1B]" />
              Saved Delivery Addresses
            </h2>
            {currentCustomer.addresses.length === 0 ? (
              <p className="mb-4 text-xs text-[#665852]">No saved delivery addresses yet.</p>
            ) : (
              <div className="mb-5 space-y-3">
                {currentCustomer.addresses.map((addr) => (
                  <div
                    key={addr.id}
                    className={`rounded-lg border p-3.5 text-xs ${addr.isDefault ? 'border-[#C89B3C] bg-[#FAF7F2]' : 'border-[#231410]/15'}`}
                  >
                    <div className="font-semibold text-[#231410]">
                      {addr.label} — {addr.recipientName}
                      {addr.isDefault && <span className="ml-2 text-[#4A0E1B]">· Default</span>}
                    </div>
                    <div className="mt-1 text-[#4A3E39]">
                      {addr.addressLine1} {addr.addressLine2}
                      <br />
                      {addr.city}, {addr.state} — <span className="font-mono-tabular">{addr.pincode}</span>
                      <br />
                      Phone: {addr.phone}
                    </div>
                    <div className="mt-2.5 flex flex-wrap gap-2">
                      {!addr.isDefault && (
                        <button
                          type="button"
                          onClick={() => {
                            const updated = currentCustomer.addresses.map((x) => ({
                              ...x,
                              isDefault: x.id === addr.id,
                            }));
                            onUpdateAccount({ ...currentCustomer, addresses: updated });
                          }}
                          className="rounded border border-[#231410]/20 px-2.5 py-1 text-[11px] font-medium hover:bg-white"
                        >
                          Set as Default
                        </button>
                      )}
                      <button
                        type="button"
                        onClick={() => {
                          setEditingAddrId(addr.id);
                          setAddrLabel(addr.label);
                          setAddrRecipient(addr.recipientName);
                          setAddrPhone(addr.phone);
                          setAddrLine1(addr.addressLine1);
                          setAddrLine2(addr.addressLine2);
                          setAddrCity(addr.city);
                          setAddrState(addr.state);
                          setAddrPincode(addr.pincode);
                        }}
                        className="rounded border border-[#231410]/20 px-2.5 py-1 text-[11px] font-medium hover:bg-white"
                      >
                        Edit
                      </button>
                      <button
                        type="button"
                        onClick={() => {
                          const updated = currentCustomer.addresses.filter((x) => x.id !== addr.id);
                          onUpdateAccount({ ...currentCustomer, addresses: updated });
                        }}
                        className="rounded border border-red-200 px-2.5 py-1 text-[11px] font-medium text-red-800 hover:bg-red-50"
                      >
                        Delete
                      </button>
                    </div>
                  </div>
                ))}
              </div>
            )}

            <h3 className="font-display mb-3 text-xl font-semibold text-[#231410]">
              {editingAddrId !== null ? 'Edit Address' : 'Add New Address'}
            </h3>
            <form onSubmit={handleSaveAddress} className="grid gap-2.5">
              <div className="grid gap-2.5 sm:grid-cols-2">
                <input
                  type="text"
                  required
                  value={addrLabel}
                  onChange={(e) => setAddrLabel(e.target.value)}
                  placeholder="Label (Home / Office)"
                  className="rounded border border-[#231410]/20 px-3 py-2 text-sm"
                />
                <input
                  type="text"
                  required
                  value={addrRecipient}
                  onChange={(e) => setAddrRecipient(e.target.value)}
                  placeholder="Recipient Name"
                  className="rounded border border-[#231410]/20 px-3 py-2 text-sm"
                />
              </div>
              <input
                type="text"
                required
                value={addrPhone}
                onChange={(e) => setAddrPhone(e.target.value)}
                placeholder="Mobile Number"
                className="rounded border border-[#231410]/20 px-3 py-2 text-sm"
              />
              <input
                type="text"
                required
                value={addrLine1}
                onChange={(e) => setAddrLine1(e.target.value)}
                placeholder="House / Street / Landmark"
                className="rounded border border-[#231410]/20 px-3 py-2 text-sm"
              />
              <input
                type="text"
                value={addrLine2}
                onChange={(e) => setAddrLine2(e.target.value)}
                placeholder="Apartment / Area (optional)"
                className="rounded border border-[#231410]/20 px-3 py-2 text-sm"
              />
              <div className="grid gap-2.5 sm:grid-cols-3">
                <input
                  type="text"
                  required
                  value={addrCity}
                  onChange={(e) => setAddrCity(e.target.value)}
                  placeholder="City"
                  className="rounded border border-[#231410]/20 px-3 py-2 text-sm"
                />
                <input
                  type="text"
                  required
                  value={addrState}
                  onChange={(e) => setAddrState(e.target.value)}
                  placeholder="State"
                  className="rounded border border-[#231410]/20 px-3 py-2 text-sm"
                />
                <input
                  type="text"
                  required
                  pattern="[0-9]{6}"
                  value={addrPincode}
                  onChange={(e) => setAddrPincode(e.target.value)}
                  placeholder="PIN Code"
                  className="font-mono-tabular rounded border border-[#231410]/20 px-3 py-2 text-sm"
                />
              </div>
              {editingAddrId === null && (
                <label className="flex items-center gap-2 text-xs text-[#4A3E39]">
                  <input type="checkbox" checked={addrDefault} onChange={(e) => setAddrDefault(e.target.checked)} />
                  Set as default shipping address
                </label>
              )}
              <div className="mt-1 flex gap-2">
                <button type="submit" className="rounded bg-[#4A0E1B] px-4 py-2 text-xs font-semibold text-white">
                  {editingAddrId !== null ? 'Update Address' : 'Save Address'}
                </button>
                {editingAddrId !== null && (
                  <button
                    type="button"
                    onClick={resetAddressForm}
                    className="rounded border border-[#231410]/20 px-4 py-2 text-xs font-semibold text-[#231410]"
                  >
                    Cancel
                  </button>
                )}
              </div>
            </form>
          </div>
        </div>
      )}

      {/* Wishlist Tab */}
      {tab === 'wishlist' && (
        <div>
          {wishlistProducts.length === 0 ? (
            <div className="rounded-xl border border-[#231410]/10 bg-white p-10 text-center text-sm text-[#665852]">
              No creations saved to your wishlist yet. Click the heart icon on any piece in the catalog to curate your favourites.
            </div>
          ) : (
            <div className="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
              {wishlistProducts.map((product) => (
                <ProductCard
                  key={product.id}
                  product={product}
                  inWishlist={true}
                  onToggleWishlist={onToggleWishlist}
                  onAddToBag={onAddToBag}
                  onOpenDetail={onOpenProduct}
                />
              ))}
            </div>
          )}
        </div>
      )}

      {/* Orders Tab */}
      {tab === 'orders' && (
        <div className="overflow-x-auto rounded-xl border border-[#231410]/10 bg-white">
          <table className="w-full text-left text-sm">
            <thead className="bg-[#F3ECE1] text-xs font-semibold">
              <tr>
                <th className="px-4 py-3">Order #</th>
                <th className="px-4 py-3">Date</th>
                <th className="px-4 py-3">Payment</th>
                <th className="px-4 py-3">Status</th>
                <th className="px-4 py-3 text-right">Total</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-[#231410]/10">
              {customerOrders.map((o) => (
                <tr key={o.id}>
                  <td className="font-mono-tabular px-4 py-3 font-semibold text-[#4A0E1B]">{o.orderNumber}</td>
                  <td className="px-4 py-3 text-xs">{o.createdAt}</td>
                  <td className="px-4 py-3 text-xs uppercase">{o.paymentMethod === 'cod' ? 'COD' : 'Bank / UPI'}</td>
                  <td className="px-4 py-3 text-xs capitalize">{o.orderStatus}</td>
                  <td className="font-mono-tabular px-4 py-3 text-right font-semibold">{formatINR(o.total)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </section>
  );
};
