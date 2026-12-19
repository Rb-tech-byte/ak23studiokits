import React from 'react';
import { motion } from 'motion/react';
import { RefreshCw, CheckCircle2, AlertTriangle, Clock, ShieldCheck, ArrowLeft, Package, DollarSign, HelpCircle } from 'lucide-react';
import { Link } from 'react-router';
import { useLanguage } from '../context/language-context';

export function RefundPolicy() {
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
          <div className="absolute top-0 right-0 w-96 h-96 bg-[#FBB034]/5 rounded-full blur-3xl pointer-events-none" />

          <div className="relative z-10">
            <div className="inline-flex items-center gap-2 px-3 py-1.5 rounded-full bg-[#FBB034]/15 border border-[#FBB034]/30 text-[#FBB034] text-xs font-bold mb-4">
              <RefreshCw className="w-4 h-4" />
              <span>{isSw ? 'DHAMANA NA MAREJESHO' : 'RETURNS & WARRANTY'}</span>
            </div>

            <h1 className="text-3xl sm:text-4xl lg:text-5xl font-black text-foreground tracking-tight">
              {isSw ? 'Sera ya Marejesho na Kubadilisha' : 'Refund & Return Policy'}
            </h1>
            <p className="text-muted-foreground text-sm sm:text-base mt-3 max-w-2xl leading-relaxed">
              {isSw
                ? 'Lengo letu kuu ni kuridhika kwako 100% na vifaa na huduma za AK23 STUDIO KITS. Hapa kuna muongozo wa wazi kuhusu jinsi ya kurejesha au kubadilisha vifaa vyako ikiwa kuna changamoto yoyote.'
                : 'Your 100% satisfaction is our top priority. We stand firmly behind the quality of our studio equipment and digital tools. Here is our straightforward refund, return, and exchange framework.'}
            </p>

            <div className="flex flex-wrap items-center gap-4 mt-6 pt-6 border-t border-border text-xs text-muted-foreground font-medium">
              <span>{isSw ? 'Muda wa Kubadilisha Vifaa:' : 'Hardware Return Window:'} <strong>{isSw ? 'Siku 7 tangu kupokea' : '7 Days from receipt'}</strong></span>
              <span>•</span>
              <span>{isSw ? 'Malipo Yanalipwa Ndani ya:' : 'Refund Processing:'} <strong>{isSw ? 'Siku 3-5 za kazi' : '3-5 Business days'}</strong></span>
            </div>
          </div>
        </motion.div>

        {/* 3 Quick Pillars Cards */}
        <div className="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-10">
          <div className="bg-card/70 border border-border rounded-2xl p-5 space-y-2">
            <Clock className="w-6 h-6 text-[#FBB034]" />
            <h3 className="font-bold text-foreground text-sm">
              {isSw ? 'Siku 7 za Jaribio' : '7-Day Return Window'}
            </h3>
            <p className="text-xs text-muted-foreground leading-relaxed">
              {isSw
                ? 'Vifaa vya studio vinaweza kubadilishwa ndani ya siku 7 iwapo vina kasoro ya kiwandani.'
                : 'Hardware equipment can be returned or exchanged within 7 days of delivery for factory faults.'}
            </p>
          </div>

          <div className="bg-card/70 border border-border rounded-2xl p-5 space-y-2">
            <ShieldCheck className="w-6 h-6 text-emerald-400" />
            <h3 className="font-bold text-foreground text-sm">
              {isSw ? 'Dhamana Halisi (Warranty)' : 'Genuine Warranty'}
            </h3>
            <p className="text-xs text-muted-foreground leading-relaxed">
              {isSw
                ? 'Bidhaa zote za kielektroniki zinakuja na dhamana rasmi ya kurekebishwa au kubadilishwa.'
                : 'All studio electronics include manufacturer warranty coverage against component failures.'}
            </p>
          </div>

          <div className="bg-card/70 border border-border rounded-2xl p-5 space-y-2">
            <DollarSign className="w-6 h-6 text-[#FBB034]" />
            <h3 className="font-bold text-foreground text-sm">
              {isSw ? 'Malipo ya Haraka' : 'Prompt Refunds'}
            </h3>
            <p className="text-xs text-muted-foreground leading-relaxed">
              {isSw
                ? 'Pesa inarejeshwa moja kwa moja kwenye namba yako ya Selcom au Mobile Money.'
                : 'Approved refunds are remitted directly to your initial mobile money or card source.'}
            </p>
          </div>
        </div>

        {/* Content Sections */}
        <div className="space-y-8 text-foreground/90 leading-relaxed text-sm sm:text-base">
          {/* Section 1: Physical Hardware */}
          <section className="bg-card/50 border border-border/80 rounded-2xl p-6 sm:p-8 space-y-4">
            <h2 className="text-xl font-black text-foreground flex items-center gap-2.5 text-[#FBB034]">
              <Package className="w-5 h-5 text-[#FBB034]" />
              {isSw ? '1. Vifaa vya Studio (Hardware Equipment)' : '1. Hardware Studio Equipment'}
            </h2>
            <p>
              {isSw
                ? 'Iwapo umenunua maikrofoni, audio interface, studio monitors, headphones, au vifuasi (accessories) na vikathibitika kuwa na kasoro:'
                : 'If you have purchased microphones, audio interfaces, studio monitors, headphones, or accessories that arrive defective or non-functional:'}
            </p>
            <ul className="space-y-2 list-disc list-inside pl-2 text-muted-foreground text-sm">
              <li>
                <strong>{isSw ? 'Masharti ya Kurudisha:' : 'Eligibility:'}</strong>{' '}
                {isSw
                  ? 'Kifaa lazima kiwe katika hali yake ya asili, kikiwa na boksi lake, nyaya, kadi ya udhamini, na vifuasi vyote vilivyokuja nacho.'
                  : 'The item must be in original condition with its original packaging, cables, documentation, and accessories.'}
              </li>
              <li>
                <strong>{isSw ? 'Uthibitisho wa Ununuzi:' : 'Proof of Purchase:'}</strong>{' '}
                {isSw
                  ? 'Risiti ya ununuzi au namba ya oda (Order ID) kutoka kwenye tovuti au mfumo wetu.'
                  : 'Your invoice or order number received via email or SMS upon payment.'}
              </li>
              <li>
                <strong>{isSw ? 'Chaguo la Mteja:' : 'Customer Options:'}</strong>{' '}
                {isSw
                  ? 'Unaweza kuchagua kubadilishiwa kifaa kipya papo hapo au kurejeshewa pesa zako zote (full refund).'
                  : 'You may choose an immediate brand-new replacement or a 100% refund.'}
              </li>
            </ul>
          </section>

          {/* Section 2: Digital Products */}
          <section className="bg-card/50 border border-border/80 rounded-2xl p-6 sm:p-8 space-y-3">
            <h2 className="text-xl font-black text-foreground flex items-center gap-2.5 text-[#FBB034]">
              <RefreshCw className="w-5 h-5 text-[#FBB034]" />
              {isSw ? '2. Bidhaa za Kidijitali (Sound Kits, Loops & Presets)' : '2. Digital Downloads & Sound Packs'}
            </h2>
            <p>
              {isSw
                ? 'Kwa sababu bidhaa za kidijitali zinaweza kupakuliwa mara moja kwenye kompyuta au simu yako, haziwezi kurudishwa mara baada ya kupakuliwa. Hata hivyo, ikiwa faili lina hitilafu, halifunguki, au kiungo cha kupakua hakifanyi kazi na timu yetu haikuweza kukutatulia tatizo ndani ya saa 48, utarejeshewa pesa zako kamili.'
                : 'Because digital sound packs, presets, and DAW templates are delivered via immediate electronic download, they are generally non-refundable once downloaded. However, if a file is defective, corrupted, or missing components and our technical team cannot resolve it within 48 hours, a full refund or alternative kit exchange will be honored.'}
            </p>
          </section>

          {/* Section 3: How to Request Refund */}
          <section className="bg-card/50 border border-border/80 rounded-2xl p-6 sm:p-8 space-y-3">
            <h2 className="text-xl font-black text-foreground flex items-center gap-2.5 text-[#FBB034]">
              <HelpCircle className="w-5 h-5 text-[#FBB034]" />
              {isSw ? '3. Hatua za Kuomba Marejesho au Mabadilishano' : '3. How to Initiate a Return or Exchange'}
            </h2>
            <ol className="space-y-3 list-decimal list-inside pl-2 text-muted-foreground text-sm">
              <li>
                <strong>{isSw ? 'Tuma Taarifa:' : 'Contact Support:'}</strong>{' '}
                {isSw
                  ? 'Tuma ujumbe kwenye WhatsApp (+255) au barua pepe ukiwa na Namba yako ya Oda (Order #).'
                  : 'Send a message via WhatsApp (+255) or email including your Order ID.'}
              </li>
              <li>
                <strong>{isSw ? 'Onyesha Kasoro:' : 'Provide Evidence:'}</strong>{' '}
                {isSw
                  ? 'Tuma picha au video fupi inayoonyesha changamoto ya kifaa.'
                  : 'Provide a quick photo or video highlighting the defect or damage.'}
              </li>
              <li>
                <strong>{isSw ? 'Uthibitishaji & Marejesho:' : 'Verification & Payout:'}</strong>{' '}
                {isSw
                  ? 'Timu yetu itathibitisha na kutoa mwongozo wa kurudisha mzigo au kurejesha malipo ndani ya siku 3-5 za kazi.'
                  : 'Our tech team will verify and dispatch your replacement or trigger your refund within 3 to 5 business days.'}
              </li>
            </ol>
          </section>

          {/* Contact Box */}
          <div className="rounded-3xl bg-secondary/40 border border-border p-6 sm:p-8 mt-10 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-6">
            <div>
              <h3 className="font-bold text-base text-foreground mb-1">
                {isSw ? 'Unahitaji usaidizi wa kifaa chako sasa?' : 'Need support with your purchased kit right now?'}
              </h3>
              <p className="text-xs sm:text-sm text-muted-foreground">
                {isSw
                  ? 'Timu yetu ya wataalamu wa studio ipo tayari kukusaidia kusanidi au kubadilisha kifaa chako.'
                  : 'Our studio engineers are available on WhatsApp and email to test or exchange your kit.'}
              </p>
            </div>
            <Link
              to="/about"
              className="px-6 py-3 rounded-2xl bg-[#FBB034] text-black font-bold text-xs hover:bg-[#FBB034]/90 transition-all shadow-md flex-shrink-0"
            >
              {isSw ? 'Msaada wa Wateja' : 'Customer Support'}
            </Link>
          </div>
        </div>
      </div>
    </div>
  );
}
