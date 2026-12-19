import { MessageCircle } from 'lucide-react';
import { motion } from 'motion/react';
import { useLanguage } from '../context/language-context';

export function WhatsAppFloat() {
  const { t } = useLanguage();
  
  // WhatsApp business number - format: country code + number (no spaces or special characters)
  // Example: For Tanzania +255 123 456 789, use: 255123456789
  const whatsappNumber = '255123456789'; // Replace with actual AK23 Studio Kits WhatsApp number
  
  const whatsappMessage = encodeURIComponent(
    t('whatsapp.defaultMessage') || 'Hi AK23 Studio Kits! I have a question about your products.'
  );
  
  const whatsappUrl = `https://wa.me/${whatsappNumber}?text=${whatsappMessage}`;

  return (
    <motion.a
      href={whatsappUrl}
      target="_blank"
      rel="noopener noreferrer"
      initial={{ scale: 0, opacity: 0 }}
      animate={{ scale: 1, opacity: 1 }}
      transition={{ duration: 0.4, delay: 1 }}
      whileHover={{ scale: 1.1 }}
      whileTap={{ scale: 0.95 }}
      className="fixed bottom-6 right-6 z-50 group"
      aria-label="Chat on WhatsApp"
    >
      {/* Pulsing Background Ring */}
      <div className="absolute inset-0 rounded-full bg-[#25D366] animate-ping opacity-75" />
      
      {/* Glow Effect */}
      <div className="absolute inset-0 rounded-full bg-[#25D366] blur-xl opacity-60 group-hover:opacity-100 transition-opacity" />
      
      {/* Main Button */}
      <div className="relative w-16 h-16 bg-[#25D366] rounded-full flex items-center justify-center shadow-lg hover:shadow-[0_0_40px_rgba(37,211,102,0.6)] transition-all">
        <MessageCircle className="h-8 w-8 text-white" />
      </div>
      
      {/* Tooltip */}
      <div className="absolute right-full mr-4 top-1/2 -translate-y-1/2 opacity-0 group-hover:opacity-100 transition-opacity pointer-events-none whitespace-nowrap">
        <div className="px-4 py-2 bg-card border border-white/10 rounded-lg shadow-lg">
          <p className="text-sm font-medium text-foreground">
            {t('whatsapp.chatWithUs')}
          </p>
        </div>
      </div>
    </motion.a>
  );
}
