import React, { useState } from 'react';
import { Check, ArrowRight, ArrowLeft } from 'lucide-react';
import { Button, Card, Field, Input, Select, Toggle } from '../components/common/ui';
import { useApp } from '../state/AppContext';
import { createCompany, ensureDefaultCategories } from '../db/repository';
import { seedDemoData } from '../db/sampleData';
import { BusinessType, Company, PackageTier } from '../core/types';
import { ownerFirstName, todayIso } from '../core/numbering';
import { useNavigate } from 'react-router-dom';
import { applyPracticeToClient } from '../core/accountant';
import { joinTeam } from '../core/sync';
import { getActiveCompany } from '../db/repository';

const PROVINCES = [
  'Eastern Cape', 'Free State', 'Gauteng', 'KwaZulu-Natal', 'Limpopo', 'Mpumalanga', 'Northern Cape', 'North West', 'Western Cape'
];

type Step = 'welcome' | 'company' | 'finish' | 'join';

/** mode "add": adding another business or client file to an existing install. */
export default function Onboarding({ mode = 'first' }: { mode?: 'first' | 'add' }) {
  const { setCompany, bumpRefresh, company: current, setAddingBusiness, setUser } = useApp();
  const adding = mode === 'add';
  const [step, setStep] = useState<Step>(adding ? 'company' : 'welcome');
  // No plan to choose up front: the free trial opens everything, and plans are shown when it ends.
  // A paid licence sets the real plan as soon as the app loads (see AppContext).
  const selectedTier: PackageTier = current?.packageTier ?? 'enterprise';
  const [created, setCreated] = useState<Company | null>(null);
  const isPartner = current?.packageTier === 'accountant_partner';
  const navigate = useNavigate();

  return (
    <div className="min-h-screen bg-brand-panel flex flex-col">
      <header className="px-8 py-5 flex items-center gap-2">
        <img src="./setwel-logo.png" alt="" className="w-8 h-8 rounded-lg" />
        <span className="font-display font-bold text-brand-navy">Setwel <span className="text-brand-green">Biz Suite</span></span>
      </header>

      {step === 'welcome' && <Welcome onNext={() => setStep('company')} onJoin={() => setStep('join')} />}
      {step === 'join' && <JoinStep onBack={() => setStep('welcome')} />}
      {adding && step === 'company' && (
        <p className="text-center text-sm text-gray-500 -mb-2">
          {isPartner ? 'Add a client. Their books are kept separate from your other clients.' : 'Add another business or branch. Its books are kept separate.'}
        </p>
      )}
      {step === 'company' && (
        <CompanyStep
          tier={selectedTier}
          onBack={() => (adding ? setAddingBusiness(false) : setStep('welcome'))}
          onDone={(company) => {
            if (adding) {
              if (isPartner) applyPracticeToClient(company.id);
              setUser(null);
              setCompany(company);
              setAddingBusiness(false);
              navigate('/dashboard');
              return;
            }
            // Keep showing onboarding until the last step; the app opens once setCompany runs.
            setCreated(company);
            setStep('finish');
          }}
        />
      )}
      {step === 'finish' && created && (
        <FinishStep
          company={created}
          onLoadDemo={(companyId) => {
            seedDemoData(companyId);
            setCompany(created);
            bumpRefresh();
            navigate('/dashboard');
          }}
          onSkip={() => {
            setCompany(created);
            navigate('/dashboard');
          }}
        />
      )}
    </div>
  );
}

function Welcome({ onNext, onJoin }: { onNext: () => void; onJoin: () => void }) {
  return (
    <div className="flex-1 flex items-center justify-center px-6">
      <div className="max-w-xl text-center">
        <h1 className="font-display text-3xl font-extrabold text-brand-navy mb-3">
          Your business finances, <span className="text-brand-green">handled with confidence.</span>
        </h1>
        <p className="text-gray-600 mb-8">
          Quotes, invoices, expenses, VAT and tax figures in one place, built for South African businesses. Setwel reminds your customers to pay, reads your receipts and tells you what's due. Works without internet.
        </p>
        <Button size="lg" onClick={onNext}>
          Get started <ArrowRight size={18} />
        </Button>
        <p className="text-xs text-gray-400 mt-4">Free for 30 days with every feature. No card needed. Choose a plan only when your trial ends.</p>
        <button onClick={onJoin} className="mt-6 text-sm font-semibold text-brand-green underline">
          This is a staff laptop: connect it with a code from the owner
        </button>
      </div>
    </div>
  );
}

/** Staff laptop: join the owner's business with the code made on the owner's laptop. */
function JoinStep({ onBack }: { onBack: () => void }) {
  const { licence, setCompany, reloadLicence, restartSync } = useApp();
  const navigate = useNavigate();
  const [code, setCode] = useState('');
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState('');

  async function handleJoin() {
    // A staff-laptop code never has 0, 1, O or I. All numbers usually means a staff login PIN was typed by mistake.
    const raw = code.replace(/[^A-Z0-9]/g, '');
    if (/^[0-9]+$/.test(raw) || /[01OI]/.test(raw)) {
      setError("That looks like a staff login PIN, not a staff-laptop code. On the owner's laptop go to Settings → Staff laptops, fill in the three boxes under \"Add a staff laptop\" and press \"Make a code\". The code looks like ABCD-EF23 (letters and numbers, never 0 or 1).");
      return;
    }
    setBusy(true);
    setError('');
    try {
      await joinTeam(licence ?? { mode: 'trial', deviceId: '' }, code);
      reloadLicence();
      restartSync();
      setCompany(getActiveCompany());
      navigate('/invoices');
    } catch (err) {
      setError(err instanceof Error ? err.message : 'Could not connect. Check the code and your internet.');
    } finally {
      setBusy(false);
    }
  }

  return (
    <div className="flex-1 flex items-center justify-center px-6">
      <div className="max-w-md w-full">
        <h1 className="font-display text-2xl font-extrabold text-brand-navy mb-2">Connect a staff laptop</h1>
        <p className="text-gray-600 mb-5 text-sm">
          On the owner's laptop, go to <strong>Settings → Staff laptops</strong>, fill in <strong>Add a staff laptop</strong> and press <strong>Make a code</strong>. Type the 8-character code it shows (like ABCD-EF23) here. This is not the staff login PIN. This laptop will make quotes and invoices for that one business, and they appear on the owner's laptop automatically.
        </p>
        <Field label="Code from the owner">
          <Input value={code} onChange={(e) => setCode(e.target.value.toUpperCase())} placeholder="ABCD-EFGH" autoFocus style={{ letterSpacing: '0.15em' }} />
        </Field>
        {error && <p className="text-sm text-status-overdue mb-3">{error}</p>}
        <div className="flex gap-2">
          <Button variant="ghost" onClick={onBack}>
            <ArrowLeft size={16} /> Back
          </Button>
          <Button onClick={handleJoin} disabled={busy || code.replace(/[^A-Z0-9]/g, '').length !== 8}>
            {busy ? 'Connecting…' : 'Connect this laptop'}
          </Button>
        </div>
        <p className="text-xs text-gray-400 mt-4">Needs internet to connect. After that it also works offline and catches up when it's back online.</p>
      </div>
    </div>
  );
}

function CompanyStep({ tier, onBack, onDone }: { tier: PackageTier; onBack: () => void; onDone: (c: any) => void }) {
  const [name, setName] = useState('');
  const [businessType, setBusinessType] = useState<BusinessType>('sole_proprietor');
  const [cipc, setCipc] = useState('');
  const [vatRegistered, setVatRegistered] = useState(false);
  const [vatNumber, setVatNumber] = useState('');
  const [industry, setIndustry] = useState('');
  const [province, setProvince] = useState('Gauteng');
  const [bankName, setBankName] = useState('');
  const [bankAccountHolder, setBankAccountHolder] = useState('');
  const [bankAccountNumber, setBankAccountNumber] = useState('');
  const [bankBranchCode, setBankBranchCode] = useState('');
  const [fyMonth, setFyMonth] = useState(3);

  const canSubmit = name.trim().length > 0;

  function handleSubmit() {
    const company = createCompany({
      name: name.trim(),
      businessType,
      cipcNumber: cipc || undefined,
      vatNumber: vatRegistered ? vatNumber : undefined,
      isVatRegistered: vatRegistered,
      vatPeriod: 'bi_monthly',
      industry: industry || undefined,
      province,
      bankName: bankName || undefined,
      bankAccountHolder: bankAccountHolder || undefined,
      bankAccountNumber: bankAccountNumber || undefined,
      bankBranchCode: bankBranchCode || undefined,
      financialYearStartMonth: fyMonth,
      packageTier: tier,
      trialStartDate: todayIso(),
      ownerAgeBand: 'under_65'
    });
    ensureDefaultCategories(company.id);
    onDone(company);
  }

  return (
    <div className="flex-1 px-6 py-8 max-w-2xl mx-auto w-full">
      <h2 className="font-display text-2xl font-bold text-brand-navy mb-1">Tell us about your business</h2>
      <p className="text-gray-500 text-sm mb-6">This takes about two minutes. You can change any of this later in Settings.</p>
      <Card>
        <Field label="Business name" required>
          <Input value={name} onChange={(e) => setName(e.target.value)} placeholder="e.g. Thabo's Electrical Services" />
        </Field>
        <div className="grid grid-cols-2 gap-4">
          <Field label="Business type" required>
            <Select value={businessType} onChange={(e) => setBusinessType(e.target.value as BusinessType)}>
              <option value="sole_proprietor">Sole Proprietor</option>
              <option value="partnership">Partnership</option>
              <option value="pty_ltd">(Pty) Ltd</option>
              <option value="cc">CC</option>
              <option value="npo">NPO</option>
            </Select>
          </Field>
          <Field label="CIPC registration number" hint="Optional">
            <Input value={cipc} onChange={(e) => setCipc(e.target.value)} placeholder="e.g. 2021/123456/07" />
          </Field>
        </div>
        <Field label="Is this business VAT registered?">
          <Toggle checked={vatRegistered} onChange={setVatRegistered} label={vatRegistered ? 'Yes, VAT registered' : 'Not yet registered'} />
        </Field>
        {vatRegistered && (
          <Field label="VAT registration number" required>
            <Input value={vatNumber} onChange={(e) => setVatNumber(e.target.value)} placeholder="10-digit VAT number" />
          </Field>
        )}
        <div className="grid grid-cols-2 gap-4">
          <Field label="Industry" hint="Optional">
            <Input value={industry} onChange={(e) => setIndustry(e.target.value)} placeholder="e.g. Electrical services" />
          </Field>
          <Field label="Province" required>
            <Select value={province} onChange={(e) => setProvince(e.target.value)}>
              {PROVINCES.map((p) => (
                <option key={p} value={p}>
                  {p}
                </option>
              ))}
            </Select>
          </Field>
        </div>
        <div className="grid grid-cols-2 gap-4">
          <Field label="Financial year start month">
            <Select value={fyMonth} onChange={(e) => setFyMonth(Number(e.target.value))}>
              {['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'].map((m, i) => (
                <option key={m} value={i + 1}>
                  {m}
                </option>
              ))}
            </Select>
          </Field>
        </div>
        <h3 className="font-display font-bold text-sm text-brand-navy mt-2 mb-3">Banking details (shown on your invoices)</h3>
        <div className="grid grid-cols-2 gap-4">
          <Field label="Bank name" hint="Optional">
            <Input value={bankName} onChange={(e) => setBankName(e.target.value)} placeholder="e.g. Capitec Business" />
          </Field>
          <Field label="Account holder" hint="Optional">
            <Input value={bankAccountHolder} onChange={(e) => setBankAccountHolder(e.target.value)} />
          </Field>
          <Field label="Account number" hint="Optional">
            <Input value={bankAccountNumber} onChange={(e) => setBankAccountNumber(e.target.value)} />
          </Field>
          <Field label="Branch code" hint="Optional">
            <Input value={bankBranchCode} onChange={(e) => setBankBranchCode(e.target.value)} />
          </Field>
        </div>
      </Card>
      <div className="flex justify-between mt-6">
        <Button variant="ghost" onClick={onBack}>
          <ArrowLeft size={16} /> Back
        </Button>
        <Button disabled={!canSubmit} onClick={handleSubmit}>
          Finish setup <ArrowRight size={16} />
        </Button>
      </div>
    </div>
  );
}

function FinishStep({ company, onLoadDemo, onSkip }: { company: Company; onLoadDemo: (companyId: string) => void; onSkip: () => void }) {
  return (
    <div className="flex-1 flex items-center justify-center px-6">
      <div className="max-w-lg text-center">
        <div className="w-14 h-14 rounded-full bg-brand-green/10 flex items-center justify-center mx-auto mb-4">
          <Check className="text-brand-green" size={28} />
        </div>
        <h2 className="font-display text-2xl font-bold text-brand-navy mb-2">You're ready{ownerFirstName(company?.name) ? `, ${ownerFirstName(company?.name)}` : ''}!</h2>
        <p className="text-gray-500 text-sm mb-8">
          Here's what most people do first: create your first customer, send a quote, and check your dashboard. Want to explore with realistic sample data first?
        </p>
        <div className="flex flex-col gap-3 items-center">
          <Button size="lg" onClick={() => company && onLoadDemo(company.id)}>
            Load sample data (Thabo's Electrical Services)
          </Button>
          <Button variant="ghost" onClick={onSkip}>
            Skip — I'll start with my own data
          </Button>
        </div>
      </div>
    </div>
  );
}
