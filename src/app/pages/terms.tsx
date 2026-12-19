import React from 'react';
import { motion } from 'motion/react';
import { FileText, Shield, CheckCircle2, AlertCircle, Scale, HelpCircle, ArrowLeft, Download, ShoppingBag, Globe } from 'lucide-react';
import { Link } from 'react-router';
import { useLanguage } from '../context/language-context';

export function Terms() {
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
              <Scale className="w-4 h-4" />
              <span>{isSw ? 'MAKUBALIANO YA KISHERIA' : 'LEGAL AGREEMENT'}</span>
            </div>

            <h1 className="text-3xl sm:text-4xl lg:text-5xl font-black text-foreground tracking-tight">
              {isSw ? 'Sheria na Masharti' : 'Terms & Conditions'}
            </h1>
            <p className="text-muted-foreground text-sm sm:text-base mt-3 max-w-2xl leading-relaxed">
              {isSw
                ? 'Karibu AK23 STUDIO KITS. Tafadhali soma sheria na masharti haya kwa makini kabla ya kutumia huduma zetu, kununua vifaa vya studio au kupakua sound kits na programu zetu.'
                : 'Welcome to AK23 STUDIO KITS. Please read these terms and conditions carefully before using our platform, purchasing studio equipment, or downloading sound kits and software.'}
            </p>

            <div className="flex flex-wrap items-center gap-4 mt-6 pt-6 border-t border-border text-xs text-muted-foreground font-medium">
              <span>{isSw ? 'Ilisasishwa Mwisho:' : 'Last Updated:'} <strong>March 2026</strong></span>
              <span>•</span>
              <span>{isSw ? 'Inatumika kwa:' : 'Applies to:'} <strong>AK23 STUDIO KITS (Web & Mobile)</strong></span>
            </div>
          </div>
        </motion.div>

        {/* Content Sections */}
        <div className="space-y-8 text-foreground/90 leading-relaxed text-sm sm:text-base">
          {/* Section 1 */}
          <section className="bg-card/50 border border-border/80 rounded-2xl p-6 sm:p-8 space-y-3">
            <h2 className="text-xl font-black text-foreground flex items-center gap-2.5 text-[#FBB034]">
              <span className="w-7 h-7 rounded-lg bg-[#FBB034]/15 text-[#FBB034] text-xs font-black flex items-center justify-center">1</span>
              {isSw ? 'Utangulizi na Makubaliano' : '1. Introduction & Acceptance'}
            </h2>
            <p>
              {isSw
                ? 'Kwa kutembelea tovuti ya AK23 STUDIO KITS au kununua bidhaa zetu, unakubali kufungwa na Sheria na Masharti haya pamoja na Sera yetu ya Faragha na Sera ya Marejesho. Ikiwa hukubaliani na sehemu yoyote ya masharti haya, hauruhusiwi kutumia jukwaa letu.'
                : 'By visiting the AK23 STUDIO KITS website or purchasing our products, you agree to be bound by these Terms and Conditions along with our Privacy Policy and Refund Policy. If you do not agree with any part of these terms, you may not access or use our services.'}
            </p>
          </section>

          {/* Section 2: Products & Licenses */}
          <section className="bg-card/50 border border-border/80 rounded-2xl p-6 sm:p-8 space-y-4">
            <h2 className="text-xl font-black text-foreground flex items-center gap-2.5 text-[#FBB034]">
              <span className="w-7 h-7 rounded-lg bg-[#FBB034]/15 text-[#FBB034] text-xs font-black flex items-center justify-center">2</span>
              {isSw ? 'Leseni za Bidhaa za Kidijitali (Sound Kits & Presets)' : '2. Digital Products & Licensing (Sound Kits & Presets)'}
            </h2>
            <p>
              {isSw
                ? 'Bidhaa zote za kidijitali (ikiwemo sample packs, drum kits, presets, loops, na templates za muziki) zinatolewa chini ya leseni ya Royalty-Free kwa ajili ya matumizi ya kibinafsi na ya kibiashara katika uzalishaji wa nyimbo:'
                : 'All digital downloads (including sample packs, drum kits, synth presets, loops, and project templates) are provided under a Royalty-Free license for personal and commercial music production:'}
            </p>
            <ul className="space-y-2 list-disc list-inside pl-2 text-muted-foreground text-sm">
              <li>
                <strong>{isSw ? 'Unachoruhusiwa:' : 'Permitted Use:'}</strong>{' '}
                {isSw
                  ? 'Kutumia sauti hizi kutengeneza nyimbo, beats, matangazo au kazi za sanaa zitakazoingizwa sokoni bila kulipa mrabaha (royalties).'
                  : 'Use these sounds in commercial or personal music productions, beats, scoring, and broadcast releases without paying royalties.'}
              </li>
              <li>
                <strong>{isSw ? 'Kilichopigwa Marufuku:' : 'Prohibited Use:'}</strong>{' '}
                {isSw
                  ? 'Hauruhusiwi kusambaza upya, kuuza, kushiriki mtandaoni, au kutoa sauti hizi kama sample pack yako binafsi.'
                  : 'You may not re-distribute, resell, share files, or package these raw audio files into your own sample library or kit.'}
              </li>
            </ul>
          </section>

          {/* Section 3: Physical Equipment & Deliveries */}
          <section className="bg-card/50 border border-border/80 rounded-2xl p-6 sm:p-8 space-y-3">
            <h2 className="text-xl font-black text-foreground flex items-center gap-2.5 text-[#FBB034]">
              <span className="w-7 h-7 rounded-lg bg-[#FBB034]/15 text-[#FBB034] text-xs font-black flex items-center justify-center">3</span>
              {isSw ? 'Vifaa vya Studio & Usafirishaji' : '3. Physical Studio Equipment & Delivery'}
            </h2>
            <p>
              {isSw
                ? 'Vifaa vyote vya studio (Microphones, Audio Interfaces, Studio Monitors, Headphones, n.k.) vinavyouzwa na AK23 STUDIO KITS ni vipya na halisi. Tunafanya usafirishaji ndani ya Dar es Salaam, mikoani kote Tanzania, na nchi za Afrika Mashariki kupitia kampuni za kuaminika za usafirishaji.'
                : 'All hardware studio equipment (Microphones, Audio Interfaces, Studio Monitors, Headphones, etc.) sold by AK23 STUDIO KITS are authentic and tested. We arrange delivery across Dar es Salaam, all regions in Tanzania, and East Africa via verified logistics partners.'}
            </p>
          </section>

          {/* Section 4: Payments & Security */}
          <section className="bg-card/50 border border-border/80 rounded-2xl p-6 sm:p-8 space-y-3">
            <h2 className="text-xl font-black text-foreground flex items-center gap-2.5 text-[#FBB034]">
              <span className="w-7 h-7 rounded-lg bg-[#FBB034]/15 text-[#FBB034] text-xs font-black flex items-center justify-center">4</span>
              {isSw ? 'Malipo na Usalama wa Miamala' : '4. Payments & Transaction Security'}
            </h2>
            <p>
              {isSw
                ? 'Malipo yetu yanasimamiwa kwa usalama wa hali ya juu kupitia Selcom Pay, Mobile Money (M-Pesa, Tigo Pesa, Airtel Money, Halopesa) na Kadi za Benki (Visa, Mastercard). Hatuhifadhi taarifa zako za kadi ya benki kwenye seva zetu.'
                : 'Transactions are secured through certified payment gateways including Selcom Pay, Mobile Money (M-Pesa, Tigo Pesa, Airtel Money, Halopesa) and Credit/Debit Cards (Visa, Mastercard). We never store raw payment card data on our servers.'}
            </p>
          </section>

          {/* Section 5: User Accounts & Reviews */}
          <section className="bg-card/50 border border-border/80 rounded-2xl p-6 sm:p-8 space-y-3">
            <h2 className="text-xl font-black text-foreground flex items-center gap-2.5 text-[#FBB034]">
              <span className="w-7 h-7 rounded-lg bg-[#FBB034]/15 text-[#FBB034] text-xs font-black flex items-center justify-center">5</span>
              {isSw ? 'Akaunti za Watumiaji na Maoni (Reviews)' : '5. User Accounts & Reviews'}
            </h2>
            <p>
              {isSw
                ? 'Wakati wa kuweka maoni (reviews) au kupakia picha na video za studio, unathibitisha kuwa taarifa hizo ni za ukweli na zinawakilisha uzoefu wako halisi na vifaa vyetu. AK23 inahifadhi haki ya kuondoa maoni yenye lugha isiyofaa au taarifa za udanganyifu.'
                : 'When submitting customer reviews, photos, or audio demos, you certify that the submission reflects your honest experience. AK23 reserves the right to moderate or remove reviews containing abusive language, spam, or misleading claims.'}
            </p>
          </section>

          {/* Contact Box */}
          <div className="rounded-3xl bg-secondary/40 border border-border p-6 sm:p-8 mt-10 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-6">
            <div>
              <h3 className="font-bold text-base text-foreground mb-1">
                {isSw ? 'Una swali lolote kuhusu sheria hizi?' : 'Have questions about these terms?'}
              </h3>
              <p className="text-xs sm:text-sm text-muted-foreground">
                {isSw
                  ? 'Wasiliana na timu yetu ya huduma kwa wateja kupitia WhatsApp au barua pepe.'
                  : 'Contact our support desk via WhatsApp or email for further clarification.'}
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
