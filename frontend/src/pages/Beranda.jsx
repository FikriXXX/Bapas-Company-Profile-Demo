import React, { useState, useEffect } from "react";
import { Link } from "react-router-dom";

const Beranda = () => {
  const [content, setContent] = useState({
    hero_headline: "Pelayanan Reintegrasi Sosial yang Berkeadilan & Humanis",
    hero_subheadline:
      "Balai Pemasyarakatan (Bapas) Kelas I Jakarta Timur/Utara berkomitmen memberikan pelayanan bimbingan, pengawasan, dan pendampingan klien pemasyarakatan secara humanis menuju reintegrasi sosial yang sukses.",
    hero_cta_text: "Jelajahi Layanan Kami",
    cta_banner_judul: "Butuh Informasi atau Konsultasi Pembimbingan?",
    cta_banner_teks:
      "Petugas Pembimbing Kemasyarakatan (PK) kami siap melayani dan mendampingi proses integrasi klien dan keluarga secara transparan dan tanpa dipungut biaya apapun (100% Gratis).",
    cta_banner_button_text: "Hubungi Layanan Terpadu",
  });

  const [latestNews, setLatestNews] = useState([]);
  const [loadingNews, setLoadingNews] = useState(true);
  const [loadVideo, setLoadVideo] = useState(false);

  useEffect(() => {
    // Only load background video on desktop (>= 768px) after page is interactive/idle
    if (typeof window !== "undefined" && window.innerWidth >= 768) {
      if ("requestIdleCallback" in window) {
        const id = window.requestIdleCallback(() => setLoadVideo(true), { timeout: 2500 });
        return () => window.cancelIdleCallback(id);
      } else {
        const timer = setTimeout(() => setLoadVideo(true), 1200);
        return () => clearTimeout(timer);
      }
    }
  }, []);

  useEffect(() => {
    const controller = new AbortController();

    // Fetch dynamic content
    fetch("/api/konten.php?halaman=beranda", { signal: controller.signal })
      .then((res) => res.json())
      .then((res) => {
        if (res && res.success && res.data) {
          setContent((prev) => ({ ...prev, ...res.data }));
        }
      })
      .catch((err) => {
        if (err.name !== "AbortError") {
          console.warn("Gagal memuat konten beranda:", err);
        }
      });

    // Fetch live published news for Sorotan Berita Terkini
    fetch("/api/berita.php?limit=6", { signal: controller.signal })
      .then((res) => res.json())
      .then((res) => {
        if (res && res.success && Array.isArray(res.data)) {
          setLatestNews(res.data);
        }
      })
      .catch((err) => {
        if (err.name !== "AbortError") {
          console.warn("Gagal memuat sorotan berita:", err);
        }
      })
      .finally(() => {
        if (!controller.signal.aborted) setLoadingNews(false);
      });

    return () => controller.abort();
  }, []);

  const formatDate = (dateStr) => {
    if (!dateStr) return "";
    const d = new Date(dateStr);
    if (isNaN(d.getTime())) return dateStr;
    return d.toLocaleDateString("id-ID", {
      day: "numeric",
      month: "long",
      year: "numeric",
    });
  };

  const featuredNews = latestNews.length > 0 ? latestNews[0] : null;
  // Artikel pertama sudah tampil sebagai kartu utama
  const listNews = latestNews.slice(1, 4);

  return (
    <div className="w-full overflow-x-hidden">
      <section className="relative min-h-[500px] sm:min-h-[560px] lg:min-h-[620px] flex items-center overflow-hidden bg-[#0A1E42] text-white py-14 sm:py-20 md:py-24">
        {/* Instant LCP Poster Background */}
        <img
          src="/videos/hero_drone_poster.webp"
          alt="Gedung Balai Pemasyarakatan Kelas I Jakarta Timur/Utara"
          fetchpriority="high"
          width="1280"
          height="720"
          className="absolute inset-0 w-full h-full object-cover object-center pointer-events-none"
        />

        {/* Lazy Desktop Video Loop */}
        {loadVideo && (
          <video
            autoPlay
            muted
            loop
            playsInline
            preload="metadata"
            className="hero-video absolute inset-0 w-full h-full object-cover object-center pointer-events-none hidden md:block"
          >
            <source src="/videos/hero_drone.webm" type="video/webm" />
            <source src="/videos/hero_drone.mp4" type="video/mp4" />
          </video>
        )}

        <div className="absolute inset-0 bg-gradient-to-br from-[#0A1E42]/90 via-[#0A1E42]/80 to-[#061530]/85 z-10"></div>
        <div className="absolute inset-0 bg-batik-pattern opacity-[0.025] bg-[length:40px_40px] z-10 mix-blend-overlay pointer-events-none"></div>

        {/* Hero Content */}
        <div className="relative z-20 max-w-7xl mx-auto px-4 sm:px-6 md:px-12 lg:px-16 w-full">
          <div className="max-w-3xl">
            <span className="text-[#E8C766] text-[11px] sm:text-xs md:text-sm font-bold tracking-widest uppercase mb-3 block">
              BALAI PEMASYARAKATAN KELAS I JAKARTA TIMUR/UTARA
            </span>

            <h1 className="text-2xl sm:text-4xl md:text-5xl lg:text-6xl font-extrabold mb-4 sm:mb-6 md:mb-8 leading-[1.2] text-white">
              {content.hero_headline}
            </h1>

            <p className="text-xs sm:text-base md:text-lg text-white/80 mb-6 sm:mb-8 md:mb-10 leading-relaxed max-w-2xl">
              {content.hero_subheadline}
            </p>

            <div className="flex flex-col sm:flex-row items-stretch sm:items-center gap-3 sm:gap-4">
              <Link
                to="/layanan"
                className="bg-[#B8901F] hover:bg-[#A37E17] text-[#0A1E42] px-6 sm:px-8 py-3 sm:py-3.5 rounded-lg font-bold text-center text-xs sm:text-sm shadow-md transition-all flex items-center justify-center gap-2 group"
              >
                <span>{content.hero_cta_text}</span>
                <span className="material-symbols-outlined text-[18px] group-hover:translate-x-1 transition-transform">
                  arrow_forward
                </span>
              </Link>

              <Link
                to="/pengaduan"
                className="border border-white/30 hover:border-white text-white px-5 sm:px-6 py-3 sm:py-3.5 rounded-lg font-semibold text-center text-xs sm:text-sm hover:bg-white/10 transition-all flex items-center justify-center gap-2"
              >
                <span className="material-symbols-outlined text-[18px]">
                  support_agent
                </span>
                <span>Layanan Pengaduan</span>
              </Link>
            </div>
          </div>
        </div>
      </section>

      {/* Sorotan Berita Terkini Section (Live CMS Query) */}
      <section className="py-14 sm:py-16 md:py-20 bg-white border-b border-border-subtle">
        <div className="max-w-7xl mx-auto px-4 sm:px-6 md:px-12 lg:px-16">
          <div className="grid grid-cols-1 lg:grid-cols-12 gap-8 lg:gap-12 items-center">
            {/* Left Column: Eyebrow + Headline + 3 Rows News List */}
            <div className="lg:col-span-7 space-y-6">
              <div>
                <div className="inline-flex items-center gap-1.5 px-3 py-1 bg-secondary/10 text-secondary rounded-full text-xs font-bold uppercase tracking-wider mb-2.5">
                  <span className="material-symbols-outlined text-sm">
                    newspaper
                  </span>
                  BERITA &amp; INFORMASI
                </div>
                <h2 className="text-2xl sm:text-3xl md:text-4xl font-extrabold text-primary mb-2 leading-tight">
                  Kabar Terbaru dari Bapas Jakarta Timur/Utara
                </h2>
                <p className="text-xs sm:text-sm text-neutral-dark/70">
                  Ikuti perkembangan kegiatan, kebijakan, dan inovasi pelayanan
                  kami.
                </p>
              </div>

              {/* 3 Compact Rows of Published Articles */}
              {listNews.length > 0 ? (
                <div className="divide-y divide-border-subtle border-y border-border-subtle min-h-[190px]">
                  {listNews.map((item) => (
                    <Link
                      key={item.id}
                      to={`/berita/${item.slug || item.id}`}
                      className="py-3.5 flex items-center justify-between gap-4 group hover:bg-neutral-light/50 px-2 rounded-lg transition-colors duration-200"
                    >
                      <div className="min-w-0 flex-1 space-y-1">
                        <div className="flex items-center gap-2">
                          <span className="px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wider bg-primary/10 text-primary group-hover:bg-[#B8901F]/20 group-hover:text-[#0A1E42] transition-colors">
                            {item.kategori}
                          </span>
                          <span className="text-[11px] text-neutral-dark/60 font-medium">
                            {formatDate(item.tanggal)}
                          </span>
                        </div>
                        <h3 className="text-xs sm:text-sm md:text-base font-bold text-primary group-hover:text-[#B8901F] transition-colors duration-200 line-clamp-1">
                          {item.judul}
                        </h3>
                      </div>
                      <span className="material-symbols-outlined text-sm text-neutral-dark/40 group-hover:text-[#B8901F] group-hover:translate-x-1 transition-all duration-200 shrink-0 hidden sm:block">
                        arrow_forward
                      </span>
                    </Link>
                  ))}
                </div>
              ) : !loadingNews ? (
                <div className="border-y border-border-subtle min-h-[190px] flex items-center justify-center text-xs sm:text-sm text-neutral-dark/60 text-center px-4">
                  {featuredNews
                    ? "Berita lainnya akan tampil di sini."
                    : "Belum ada berita yang dapat ditampilkan."}
                </div>
              ) : (
                <div className="divide-y divide-border-subtle border-y border-border-subtle min-h-[190px]">
                  {[1, 2, 3].map((n) => (
                    <div key={n} className="py-3.5 px-2 space-y-2">
                      <div className="flex items-center gap-2">
                        <div className="w-16 h-3 bg-slate-200 rounded animate-pulse"></div>
                        <div className="w-20 h-3 bg-slate-100 rounded animate-pulse"></div>
                      </div>
                      <div className="w-3/4 h-4 bg-slate-200 rounded animate-pulse"></div>
                    </div>
                  ))}
                </div>
              )}

              {/* Button: Lihat Semua Berita */}
              <div className="pt-2">
                <Link
                  to="/galeri"
                  className="border-2 border-primary text-primary px-5 sm:px-6 py-2.5 sm:py-3 rounded-lg hover:bg-primary hover:text-white transition-all duration-300 font-bold inline-flex items-center gap-2 text-center text-xs sm:text-sm group"
                >
                  <span>Lihat Semua Berita</span>
                  <span className="material-symbols-outlined text-base group-hover:translate-x-1 transition-transform duration-200">
                    arrow_forward
                  </span>
                </Link>
              </div>
            </div>

            {/* Right Column: Featured Visual News Card */}
            <div className="lg:col-span-5 w-full flex justify-center">
              {featuredNews ? (
                <Link
                  to={`/berita/${featuredNews.slug || featuredNews.id}`}
                  className="w-full max-w-md bg-white border border-border-subtle hover:border-[#B8901F] rounded-xl shadow-md flex flex-col justify-between overflow-hidden transition-all duration-300 hover:scale-[1.01] hover:shadow-xl group"
                >
                  {/* Image with Category Badge & Hover Overlay */}
                  <div className="relative w-full aspect-[16/10] overflow-hidden bg-slate-100">
                    <img
                      alt={featuredNews.judul}
                      loading="lazy"
                      decoding="async"
                      width="600"
                      height="375"
                      className="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500"
                      src={
                        featuredNews.foto_path ||
                        "https://images.unsplash.com/photo-1573496359142-b8d87734a5a2?q=80&w=800&auto=format&fit=crop"
                      }
                    />
                    {/* Category Pill Overlay */}
                    <div className="absolute top-3.5 left-3.5 bg-[#B8901F] text-[#0A1E42] font-bold text-[11px] uppercase tracking-wider px-2.5 py-0.5 rounded-[6px] shadow-md z-10">
                      {featuredNews.kategori}
                    </div>

                    {/* Hover Overlay with Excerpt & Prompt */}
                    <div className="absolute inset-0 bg-gradient-to-t from-[#0A1E42]/95 via-[#0A1E42]/60 to-transparent opacity-0 group-hover:opacity-100 transition-opacity duration-200 p-5 flex flex-col justify-end text-white">
                      <p className="text-xs text-white/90 line-clamp-3 leading-relaxed mb-2.5">
                        {featuredNews.excerpt}
                      </p>
                      <span className="text-xs font-bold text-[#E8C766] inline-flex items-center gap-1.5">
                        Baca Selengkapnya
                        <span className="material-symbols-outlined text-sm">
                          arrow_forward
                        </span>
                      </span>
                    </div>
                  </div>

                  {/* Caption & Date below the image */}
                  <div className="p-4 sm:p-5 space-y-1 border-t border-border-subtle bg-white">
                    <div className="flex items-center gap-1.5 text-[11px] text-[#22262E]/60 font-medium">
                      <span className="material-symbols-outlined text-xs text-[#B8901F]">
                        calendar_today
                      </span>
                      <span>{formatDate(featuredNews.tanggal)}</span>
                    </div>
                    <h3 className="text-sm sm:text-base md:text-lg font-bold text-primary group-hover:text-[#B8901F] transition-colors duration-200 line-clamp-2 leading-snug">
                      {featuredNews.judul}
                    </h3>
                  </div>
                </Link>
              ) : (
                <div className="w-full max-w-md aspect-[4/3] rounded-xl border border-dashed border-border-subtle bg-neutral-light flex flex-col items-center justify-center p-6 text-center text-xs text-neutral-dark/60">
                  <span className="material-symbols-outlined text-4xl text-neutral-dark/30 mb-2">
                    newspaper
                  </span>
                  <p>Berita utama akan segera ditampilkan di sini.</p>
                </div>
              )}
            </div>
          </div>
        </div>
      </section>

      {/* Consultation Banner Section */}
      <section className="py-12 sm:py-16 bg-[#0A1E42] text-white border-t border-[#061530]">
        <div className="max-w-7xl mx-auto px-4 sm:px-6 md:px-12 lg:px-16 text-center">
          <div className="max-w-2xl mx-auto space-y-3 sm:space-y-4">
            <h3 className="text-xl sm:text-2xl md:text-3xl font-bold text-white leading-snug">
              {content.cta_banner_judul}
            </h3>
            <p className="text-xs sm:text-sm text-white/80 leading-relaxed">
              {content.cta_banner_teks}
            </p>
            <div className="pt-2 sm:pt-4">
              <Link
                to="/kontak"
                className="inline-flex items-center gap-2 px-5 sm:px-6 py-2.5 sm:py-3 rounded-lg bg-[#B8901F] hover:bg-[#A37E17] text-[#0A1E42] font-bold text-xs sm:text-sm shadow-md transition-all"
              >
                <span>{content.cta_banner_button_text}</span>
                <span className="material-symbols-outlined text-[18px]">
                  contact_phone
                </span>
              </Link>
            </div>
          </div>
        </div>
      </section>
    </div>
  );
};

export default Beranda;
