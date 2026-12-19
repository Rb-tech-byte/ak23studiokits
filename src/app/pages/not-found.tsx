import { Link } from 'react-router';
import { Home } from 'lucide-react';
import { useLanguage } from '../context/language-context';

export function NotFound() {
  const { t } = useLanguage();
  
  return (
    <div className="container mx-auto px-4 py-20 text-center">
      <h1 className="text-6xl font-bold mb-4 bg-gradient-to-r from-[#a855f7] to-[#06b6d4] bg-clip-text text-transparent">
        404
      </h1>
      <h2 className="text-3xl font-bold mb-4">{t('notFound.title')}</h2>
      <p className="text-xl text-muted-foreground mb-8">
        {t('notFound.description')}
      </p>
      <Link
        to="/"
        className="inline-flex items-center gap-2 px-6 py-3 bg-[#a855f7] text-white rounded-lg hover:bg-[#9333ea] transition-colors"
      >
        <Home className="h-5 w-5" />
        {t('notFound.goHome')}
      </Link>
    </div>
  );
}