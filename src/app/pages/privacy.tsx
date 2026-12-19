import React from 'react';
import { motion } from 'motion/react';
import { ShieldCheck, Lock, Eye, Database, Bell, ArrowLeft, Mail, Phone, MapPin } from 'lucide-react';
import { Link } from 'react-router';
import { useLanguage } from '../context/language-context';

export function Privacy() {
  const { language } = useLanguage();
  const isSw = language === 'sw';

  return (
    <div className="min-h-screen pt-28 pb-20 bg-background text-foreground transition-colors duration-300">
      <div className="container mx-auto px-4 max-w-4xl">
        {/* Navigation Breadcrumb */}
        <div className="mb-6">
          <Link
            to="/"
            className="inline-flex items-center gap-2 text-xs font-semibold text-muted-foreground hover:text-[#FBB034] transition-colors"
          >
            <ArrowLeft className="w-4 h-4" />
            {isSw ? 'Rudi Nyumbani' : 'Back to Home'}
          </Link>
        </div>

        {/* Header Hero */}
        <motion.div
          initial={{ opacity: 0, y: 15 }}
          animate={{ opacity: 1, y: 0 }}
          className="bg-card border border-border rounded-3xl p-6 sm:p-10 mb-10 shadow-xl relative overflow-hidden"
        >
          <div className="absolute top-0 right-0 w-96 h-96 bg-emerald-500/5 rounded-full blur-3xl pointer-events-none" />

          <div className="relative z-10">
            <div className="inline-flex items-center gap-2 px-3 py-1.5 rounded-full bg-emerald-500/10 border border-emerald-500/20 text-emerald-400 text-xs font-bold mb-4">
              <ShieldCheck className="w-4 h-4" />
              <span>{isSw ? 'ULINZI WA TAARIFA' : 'DATA PROTECTION & PRIVACY'}</span>
            </div>

            <h1 className="text-3xl sm:text-4xl lg:text-5xl font-black text-foreground tracking-tight">
              {isSw ? 'Sera ya Faragha' : 'Privacy Policy'}
            </h1>
            <p className="text-muted-foreground text-sm sm:text-base mt-3 max-w-2xl leading-relaxed">
              {isSw
                ? 'AK23 STUDIO KITS inatambua umuhimu wa kulinda taarifa zako binafsi. Sera hii inaeleza jinsi tunavyokusanya, kutumia na kulinda taarifa zako unaponunua au kutumia huduma zetu.'
                : 'AK23 STUDIO KITS is committed to protecting your privacy. This policy details how we collect, handle, and safeguard your personal information when you browse our store, create an account, or complete an order.'}
            </p>

            <div className="flex flex-wrap items-center gap-4 mt-6 pt-6 border-t border-border text-xs text-muted-foreground font-medium">
              <span>{isSw ? 'Ilisasishwa Mwisho:' : 'Last Updated:'} <strong>March 2026</strong></span>
              <span>•</span>
              <span>{isSw ? 'Uzingatiaji:' : 'Compliance:'} <strong>Tanzania Data Protection Act & International Standards</strong></span>
            </div>
          </div>
        </motion.div>

        {/* Content Sections */}
        <div className="space-y-8 text-foreground/90 leading-relaxed text-sm sm:text-base">
          {/* Section 1: Information Collected */}
          <section className="bg-card/50 border border-border/80 rounded-2xl p-6 sm:p-8 space-y-4">
            <h2 className="text-xl font-black text-foreground flex items-center gap-2.5 text-[#FBB034]">
              <Lock className="w-5 h-5 text-[#FBB034]" />
              {isSw ? '1. Taarifa Tunazokusanya' : '1. Information We Collect'}
            </h2>
            <p>
              {isSw
                ? 'Tunakusanya taarifa muhimu tu zinazohitajika ili kukamilisha oda yako na kukupa huduma bora zaidi:'
                : 'We collect only essential information required to fulfill your orders, provide instant software delivery, and enhance your shopping experience:'}
            </p>
            <ul className="space-y-2 list-disc list-inside pl-2 text-muted-foreground text-sm">
              <li>
                <strong>{isSw ? 'Taarifa za Mawasiliano:' : 'Contact Information:'}</strong>{' '}
                {isSw ? 'Jina lako, namba ya simu, na anwani ya barua pepe (email).' : 'Your name, phone number, and email address for order notifications.'}
              </li>
              <li>
                <strong>{isSw ? 'Taarifa za Usafirishaji:' : 'Delivery Details:'}</strong>{' '}
                {isSw ? 'Mkoa, mji, na anwani ya kufikisha vifaa vya studio.' : 'City, region, physical delivery address or pick-up terminal.'}
              </li>
              <li>
                <strong>{isSw ? 'Historia ya Miamala:' : 'Transaction Data:'}</strong>{' '}
                {isSw ? 'Kumbukumbu ya bidhaa ulizonunua na stakabadhi za malipo (Selcom / Mobile Money).' : 'Receipt IDs and payment reference numbers for purchases.'}
              </li>
            </ul>
          </section>

          {/* Section 2: How We Use Information */}
          <section className="bg-card/50 border border-border/80 rounded-2xl p-6 sm:p-8 space-y-4">
            <h2 className="text-xl font-black text-foreground flex items-center gap-2.5 text-[#FBB034]">
              <Eye className="w-5 h-5 text-[#FBB034]" />
              {isSw ? '2. Jinsi Tunavyotumia Taarifa Zako' : '2. How We Use Your Information'}
            </h2>
            <p>
              {isSw
                ? 'Taarifa zako zote zinatumika kwa malengo halali ya kiutendaji pekee:'
                : 'Your data is strictly utilized for legitimate operational requirements:'}
            </p>
            <ul className="space-y-2 list-disc list-inside pl-2 text-muted-foreground text-sm">
              <li>{isSw ? 'Kukamilisha na kusafirisha oda za vifaa vya studio.' : 'Fulfilling and dispatching your hardware studio kit orders.'}</li>
              <li>{isSw ? 'Kukupa viungo vya kupakua sound kits na leseni za kidijitali papo hapo.' : 'Generating and serving instant digital download links.'}</li>
              <li>{isSw ? 'Kukutumia taarifa za maendeleo ya mzigo na ankara za kielektroniki.' : 'Sending order tracking updates, SMS/email alerts, and digital invoices.'}</li>
              <li>{isSw ? 'Kutoa huduma na usaidizi wa kiufundi pale unapohitaji msaada.' : 'Providing customer care and technical support for your studio setup.'}</li>
            </ul>
          </section>

          {/* Section 3: Third-Party Sharing */}
          <section className="bg-card/50 border border-border/80 rounded-2xl p-6 sm:p-8 space-y-3">
            <h2 className="text-xl font-black text-foreground flex items-center gap-2.5 text-[#FBB034]">
              <Database className="w-5 h-5 text-[#FBB034]" />
              {isSw ? '3. Kushiriki Taarifa na Wahusika Wengine' : '3. Sharing With Trusted Partners'}
            </h2>
            <p>
              {isSw
                ? 'Hatuuzi, hatukodishi, wala hatutoi taarifa zako kwa mtu au kampuni ya matangazo. Tunashiriki taarifa zako za msingi tu na washirika wetu wanaoaminika (kama vile Selcom kwa ajili ya usindikaji wa malipo, na kampuni zilizoidhinishwa za usafirishaji wa mizigo).'
                : 'We never sell, rent, or trade your personal data with third-party advertisers. Information is solely shared with authorized technical partners (such as Selcom for secure payment clearance, and accredited parcel couriers for dispatch).'}
            </p>
          </section>

          {/* Section 4: Security of Your Data */}
          <section className="bg-card/50 border border-border/80 rounded-2xl p-6 sm:p-8 space-y-3">
            <h2 className="text-xl font-black text-foreground flex items-center gap-2.5 text-[#FBB034]">
              <ShieldCheck className="w-5 h-5 text-[#FBB034]" />
              {isSw ? '4. Usalama wa Taarifa Zako' : '4. Security Measures'}
            </h2>
            <p>
              {isSw
                ? 'Tunatumia mifumo ya kisasa ya usimbaji fiche (SSL / TLS 256-bit encryption), seva salama, na ulinzi wa mara kwa mara wa mtandao ili kuzuia ufikiaji usioidhinishwa wa akaunti yako na miamala yako.'
                : 'We enforce industry-standard security protocols including 256-bit SSL encryption, firewalled cloud architecture, and tokenized credentials to guard against unauthorized access, loss, or manipulation.'}
            </p>
          </section>

          {/* Contact Box */}
          <div className="rounded-3xl bg-secondary/40 border border-border p-6 sm:p-8 mt-10 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-6">
            <div>
              <h3 className="font-bold text-base text-foreground mb-1">
                {isSw ? 'Je, ungependa kubadilisha au kufuta taarifa zako?' : 'Need to update or delete your personal data?'}
              </h3>
              <p className="text-xs sm:text-sm text-muted-foreground">
                {isSw
                  ? 'Una haki ya kuomba nakala ya taarifa zako au kufutwa kwa akaunti yako wakati wowote.'
                  : 'You have full rights under data privacy regulations to request a data report or account removal.'}
              </p>
            </div>
            <Link
              to="/about"
              className="px-6 py-3 rounded-2xl bg-[#FBB034] text-black font-bold text-xs hover:bg-[#FBB034]/90 transition-all shadow-md flex-shrink-0"
            >
              {isSw ? 'Wasiliana Nasi' : 'Contact Support'}
            </Link>
          </div>
        </div>
      </div>
    </div>
  );
}
