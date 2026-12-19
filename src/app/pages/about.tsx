import { Users, Zap, Shield, Heart, TrendingUp, Award, MessageCircle, Play, Sparkles } from 'lucide-react';
import { motion } from 'motion/react';
import { Link } from 'react-router';
import { useLanguage } from '../context/language-context';
import { useState, useEffect } from 'react';

export function About() {
  const { t } = useLanguage();
  const [currentImageIndex, setCurrentImageIndex] = useState(0);

  const features = [
    {
      icon: Zap,
      title: t('about.features.instant.title'),
      description: t('about.features.instant.description'),
      color: '#FBB034',
    },
    {
      icon: Shield,
      title: t('about.features.support.title'),
      description: t('about.features.support.description'),
      color: '#FBB034',
    },
    {
      icon: Users,
      title: t('about.features.community.title'),
      description: t('about.features.community.description'),
      color: '#FBB034',
    },
    {
      icon: Award,
      title: t('about.features.quality.title'),
      description: t('about.features.quality.description'),
      color: '#FBB03400',
    },
  ];

  const stats = [
    { label: 'Sound Packs', value: '500+' },
    { label: 'Products Available', value: '2,000+' },
    { label: 'Happy Customers', value: '50,000+' },
    { label: 'Countries Served', value: '120+' },
  ];

  // Hero background gallery
  const heroImages = [
    'https://images.unsplash.com/photo-1764669930307-4ba89f8469af?crop=entropy&cs=tinysrgb&fit=max&fm=jpg&q=80&w=1920',
    'https://images.unsplash.com/photo-1769509068789-f242b5a6fc47?crop=entropy&cs=tinysrgb&fit=max&fm=jpg&q=80&w=1920',
    'https://images.unsplash.com/photo-1642178225043-f299072af862?crop=entropy&cs=tinysrgb&fit=max&fm=jpg&q=80&w=1920',
  ];

  // Studio gallery images
  const studioImages = [
    {
      url: 'https://images.unsplash.com/photo-1615268734097-12b6b02ca8ff?crop=entropy&cs=tinysrgb&fit=max&fm=jpg&q=80&w=800',
      title: 'Professional Mixing Console',
    },
    {
      url: 'https://images.unsplash.com/photo-1634286050107-567499885ff9?crop=entropy&cs=tinysrgb&fit=max&fm=jpg&q=80&w=800',
      title: 'Synthesizer Studio Setup',
    },
    {
      url: 'https://images.unsplash.com/photo-1648924416550-12c90c8ba3f1?crop=entropy&cs=tinysrgb&fit=max&fm=jpg&q=80&w=800',
      title: 'Studio Headphones',
    },
    {
      url: 'https://images.unsplash.com/photo-1678356434281-0ef01a3ac02d?crop=entropy&cs=tinysrgb&fit=max&fm=jpg&q=80&w=800',
      title: 'Recording Microphone',
    },
    {
      url: 'https://images.unsplash.com/photo-1767915346316-fd7a44868818?crop=entropy&cs=tinysrgb&fit=max&fm=jpg&q=80&w=800',
      title: 'Music Production Laptop',
    },
    {
      url: 'https://images.unsplash.com/photo-1679931942077-0be253938a30?crop=entropy&cs=tinysrgb&fit=max&fm=jpg&q=80&w=800',
      title: 'Sound Engineer Mixing',
    },
  ];

  // Community images
  const communityImages = [
    'https://images.unsplash.com/photo-1666102723236-682f868c84bd?crop=entropy&cs=tinysrgb&fit=max&fm=jpg&q=80&w=600',
    'https://images.unsplash.com/photo-1764669930307-4ba89f8469af?crop=entropy&cs=tinysrgb&fit=max&fm=jpg&q=80&w=600',
    'https://images.unsplash.com/photo-1642178225043-f299072af862?crop=entropy&cs=tinysrgb&fit=max&fm=jpg&q=80&w=600',
  ];

  // Auto-rotate hero images
  useEffect(() => {
    const interval = setInterval(() => {
      setCurrentImageIndex((prev) => (prev + 1) % heroImages.length);
    }, 5000);
    return () => clearInterval(interval);
  }, []);

  return (
    <div className="min-h-screen">
      {/* Hero Section with Image Slider */}
      <section className="relative overflow-hidden border-b border-[#FBB034]/20 h-[70vh] md:h-[80vh]">
        {/* Background Image Gallery */}
        <div className="absolute inset-0">
          {heroImages.map((image, index) => (
            <motion.div
              key={image}
              initial={{ opacity: 0 }}
              animate={{ 
                opacity: currentImageIndex === index ? 1 : 0,
                scale: currentImageIndex === index ? 1 : 1.1,
              }}
              transition={{ duration: 1 }}
              className="absolute inset-0"
            >
              <img
                src={image}
                alt={`Studio ${index + 1}`}
                className="w-full h-full object-cover"
              />
            </motion.div>
          ))}
          
          {/* Gradient Overlay */}
          <div className="absolute inset-0 bg-gradient-to-b from-background/90 via-background/70 to-background" />
          <div className="absolute inset-0 bg-gradient-to-r from-[#FBB034]/20 via-transparent to-[#FBB034]/20" />
        </div>

        {/* Hero Content */}
        <div className="relative container mx-auto px-4 h-full flex flex-col justify-center text-center">
          <motion.div
            initial={{ opacity: 0, y: 30 }}
            animate={{ opacity: 1, y: 0 }}
            transition={{ duration: 0.8 }}
          >
            <motion.div
              initial={{ opacity: 0, scale: 0.9 }}
              animate={{ opacity: 1, scale: 1 }}
              transition={{ duration: 0.6, delay: 0.2 }}
              className="inline-flex items-center gap-2 px-4 py-2 rounded-full bg-[#FBB034]/20 border border-[#FBB034]/30 backdrop-blur-sm mb-6"
            >
              <Sparkles className="h-4 w-4 text-[#FBB034]" />
              <span className="text-sm">{t('about.title')}</span>
            </motion.div>

            <h1 className="text-5xl md:text-7xl font-bold mb-6">
              {t('about.subtitle').split(',')[0]}
              <br />
              <span className="bg-gradient-to-r from-[#FBB034] via-[#FBB034] to-[#FBB034] bg-clip-text text-transparent">
                {t('about.subtitle').split(',')[1]}
              </span>
            </h1>
            <p className="text-xl text-muted-foreground max-w-3xl mx-auto mb-8">
              {t('about.missionText')}
            </p>

            {/* Image indicators */}
            <div className="flex gap-2 justify-center">
              {heroImages.map((_, index) => (
                <button
                  key={index}
                  onClick={() => setCurrentImageIndex(index)}
                  className={`h-2 rounded-full transition-all ${
                    currentImageIndex === index
                      ? 'w-8 bg-[#FBB034]'
                      : 'w-2 bg-white/30 hover:bg-white/50'
                  }`}
                />
              ))}
            </div>
          </motion.div>
        </div>
      </section>

      {/* Stats Section */}
      <section className="py-16 bg-gradient-to-b from-transparent to-card/30">
        <div className="container mx-auto px-4">
          <div className="grid grid-cols-2 lg:grid-cols-4 gap-6">
            {stats.map((stat, index) => (
              <motion.div
                key={stat.label}
                initial={{ opacity: 0, y: 20 }}
                whileInView={{ opacity: 1, y: 0 }}
                transition={{ duration: 0.4, delay: index * 0.1 }}
                viewport={{ once: true }}
                className="text-center p-6 rounded-2xl border border-[#FBB034]/20 bg-card backdrop-blur-sm"
              >
                <p className="text-4xl md:text-5xl font-bold bg-gradient-to-r from-[#FBB034] to-[#FBB034] bg-clip-text text-transparent mb-2">
                  {stat.value}
                </p>
                <p className="text-muted-foreground">{stat.label}</p>
              </motion.div>
            ))}
          </div>
        </div>
      </section>

      {/* Mission Section with Image */}
      <section className="py-20">
        <div className="container mx-auto px-4">
          <div className="grid lg:grid-cols-2 gap-12 items-center max-w-6xl mx-auto">
            <motion.div
              initial={{ opacity: 0, x: -30 }}
              whileInView={{ opacity: 1, x: 0 }}
              transition={{ duration: 0.6 }}
              viewport={{ once: true }}
            >
              <h2 className="text-4xl md:text-5xl font-bold mb-6">
                {t('about.ourMission')}
              </h2>
              <p className="text-xl text-muted-foreground leading-relaxed mb-6">
                {t('about.missionText')}
              </p>
              <p className="text-lg text-muted-foreground leading-relaxed">
                {t('about.storyText')}
              </p>
            </motion.div>

            <motion.div
              initial={{ opacity: 0, x: 30 }}
              whileInView={{ opacity: 1, x: 0 }}
              transition={{ duration: 0.6 }}
              viewport={{ once: true }}
              className="relative"
            >
              <div className="absolute inset-0 bg-gradient-to-br from-[#FBB034]/30 to-[#FBB034]/30 rounded-3xl blur-3xl" />
              <img
                src="https://images.unsplash.com/photo-1666102723236-682f868c84bd?crop=entropy&cs=tinysrgb&fit=max&fm=jpg&q=80&w=800"
                alt="Music production team"
                className="relative rounded-3xl border border-[#FBB034]/30 shadow-2xl"
              />
            </motion.div>
          </div>
        </div>
      </section>

      {/* Studio Gallery Section */}
      <section className="py-20 bg-gradient-to-b from-transparent to-card/30">
        <div className="container mx-auto px-4">
          <motion.div
            initial={{ opacity: 0, y: 20 }}
            whileInView={{ opacity: 1, y: 0 }}
            transition={{ duration: 0.6 }}
            viewport={{ once: true }}
            className="text-center mb-12"
          >
            <h2 className="text-4xl md:text-5xl font-bold mb-4">
              Professional Studio Equipment
            </h2>
            <p className="text-xl text-muted-foreground max-w-2xl mx-auto">
              Explore the tools and equipment trusted by professional music creators worldwide
            </p>
          </motion.div>

          {/* Masonry Grid Gallery */}
          <div className="grid grid-cols-2 md:grid-cols-3 gap-4">
            {studioImages.map((image, index) => (
              <motion.div
                key={image.url}
                initial={{ opacity: 0, y: 20 }}
                whileInView={{ opacity: 1, y: 0 }}
                transition={{ duration: 0.4, delay: index * 0.1 }}
                viewport={{ once: true }}
                className={`relative group cursor-pointer overflow-hidden rounded-2xl ${
                  index === 0 || index === 5 ? 'md:row-span-2' : ''
                }`}
              >
                <img
                  src={image.url}
                  alt={image.title}
                  className="w-full h-full object-cover transition-transform duration-500 group-hover:scale-110"
                />
                
                {/* Overlay */}
                <div className="absolute inset-0 bg-gradient-to-t from-background via-background/50 to-transparent opacity-0 group-hover:opacity-100 transition-opacity duration-300">
                  <div className="absolute bottom-0 left-0 right-0 p-6">
                    <h3 className="text-lg font-bold mb-2">{image.title}</h3>
                    <div className="flex items-center gap-2 text-[#FBB034]">
                      <Play className="h-4 w-4" />
                      <span className="text-sm">View Details</span>
                    </div>
                  </div>
                </div>

                {/* Glow Effect */}
                <div className="absolute inset-0 opacity-0 group-hover:opacity-100 transition-opacity duration-300">
                  <div className="absolute inset-0 bg-gradient-to-r from-[#FBB034]/20 to-[#FBB034]/20" />
                </div>
              </motion.div>
            ))}
          </div>
        </div>
      </section>

      {/* Features Section */}
      <section className="py-20">
        <div className="container mx-auto px-4">
          <motion.div
            initial={{ opacity: 0, y: 20 }}
            whileInView={{ opacity: 1, y: 0 }}
            transition={{ duration: 0.6 }}
            viewport={{ once: true }}
            className="text-center mb-12"
          >
            <h2 className="text-4xl md:text-5xl font-bold mb-4">
              {t('about.whyChooseUs')}
            </h2>
            <p className="text-xl text-muted-foreground max-w-2xl mx-auto">
              We're committed to providing the best professional sounds for music producers
            </p>
          </motion.div>

          <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6">
            {features.map((feature, index) => (
              <motion.div
                key={feature.title}
                initial={{ opacity: 0, y: 20 }}
                whileInView={{ opacity: 1, y: 0 }}
                transition={{ duration: 0.4, delay: index * 0.1 }}
                viewport={{ once: true }}
                whileHover={{ y: -5 }}
                className="p-6 rounded-2xl border border-[#FBB034]/20 bg-card/50 backdrop-blur-sm hover:border-[#FBB034]/40 transition-all group"
              >
                <div
                  className="w-14 h-14 rounded-xl mb-4 flex items-center justify-center bg-gradient-to-br from-[#FBB034]/20 to-transparent border border-[#FBB034]/30 group-hover:scale-110 transition-transform"
                  style={{ boxShadow: `0 0 20px ${feature.color}40` }}
                >
                  <feature.icon className="h-7 w-7" style={{ color: feature.color }} />
                </div>
                <h3 className="text-xl font-bold mb-2">{feature.title}</h3>
                <p className="text-muted-foreground text-sm">{feature.description}</p>
              </motion.div>
            ))}
          </div>
        </div>
      </section>

      {/* Community Section with Images */}
      <section className="py-20 bg-gradient-to-b from-transparent to-card/30 relative overflow-hidden">
        {/* Background Images */}
        <div className="absolute inset-0 opacity-10">
          <div className="grid grid-cols-3 h-full">
            {communityImages.map((image, index) => (
              <div key={index} className="relative">
                <img
                  src={image}
                  alt={`Community ${index + 1}`}
                  className="w-full h-full object-cover"
                />
              </div>
            ))}
          </div>
        </div>

        <div className="relative container mx-auto px-4">
          <div className="max-w-4xl mx-auto">
            <motion.div
              initial={{ opacity: 0, y: 20 }}
              whileInView={{ opacity: 1, y: 0 }}
              transition={{ duration: 0.6 }}
              viewport={{ once: true }}
              className="text-center backdrop-blur-sm bg-background/80 rounded-3xl p-12 border border-[#FBB034]/20"
            >
              <div className="w-20 h-20 mx-auto mb-6 rounded-full bg-gradient-to-br from-[#FBB034]/20 to-[#FBB034]/20 flex items-center justify-center">
                <Heart className="h-10 w-10 text-[#FBB034]" />
              </div>
              <h2 className="text-4xl md:text-5xl font-bold mb-6">
                {t('about.joinCommunity')}
              </h2>
              <p className="text-xl text-muted-foreground mb-8 leading-relaxed">
                {t('about.communityText')}
              </p>
              <div className="flex flex-col sm:flex-row gap-4 justify-center">
                <a
                  href="#"
                  className="inline-flex items-center justify-center gap-2 px-8 py-4 bg-[#FBB034] text-white rounded-xl hover:bg-[#FBB034] transition-all hover:shadow-[0_0_30px_rgba(168,85,247,0.5)]"
                >
                  <MessageCircle className="h-5 w-5" />
                  Join Discord
                </a>
                <Link
                  to="/products"
                  className="inline-flex items-center justify-center gap-2 px-8 py-4 border border-[#FBB034]/30 text-foreground rounded-xl hover:bg-[#FBB034]/10 transition-all"
                >
                  Browse Products
                </Link>
              </div>
            </motion.div>
          </div>
        </div>
      </section>

      {/* CTA Section with Background Image */}
      <section className="py-20 relative overflow-hidden">
        <div className="absolute inset-0">
          <img
            src="https://images.unsplash.com/photo-1634286050107-567499885ff9?crop=entropy&cs=tinysrgb&fit=max&fm=jpg&q=80&w=1920"
            alt="Music studio"
            className="w-full h-full object-cover"
          />
          <div className="absolute inset-0 bg-gradient-to-r from-background/95 via-background/90 to-background/95" />
          <div className="absolute inset-0 bg-gradient-to-r from-[#FBB034]/20 via-[#FBB034]/20 to-[#FBB034]/20" />
        </div>
        
        <div className="relative container mx-auto px-4 text-center">
          <motion.div
            initial={{ opacity: 0, y: 20 }}
            whileInView={{ opacity: 1, y: 0 }}
            transition={{ duration: 0.6 }}
            viewport={{ once: true }}
          >
            <h2 className="text-4xl md:text-6xl font-bold mb-6">
              {t('about.startSelling')}
            </h2>
            <p className="text-xl text-muted-foreground mb-8 max-w-2xl mx-auto">
              Start your journey with professional tools and join thousands of successful producers
            </p>
            <Link
              to="/products"
              className="inline-flex items-center gap-2 px-8 py-4 bg-[#FBB034] text-white rounded-xl hover:bg-[#FBB034] transition-all hover:shadow-[0_0_30px_rgba(168,85,247,0.5)]"
            >
              Start Producing
              <TrendingUp className="h-5 w-5" />
            </Link>
          </motion.div>
        </div>
      </section>
    </div>
  );
}
