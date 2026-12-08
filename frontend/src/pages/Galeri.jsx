import React, { useState, useEffect, useRef, useCallback } from "react";
import { Link } from "react-router-dom";
import StatusNotice from "../components/StatusNotice";

// 1 artikel utama + 12 kartu per muatan
const PAGE_SIZE = 13;

const Galeri = () => {
  const [activeCategory, setActiveCategory] = useState("Semua");
  const [articles, setArticles] = useState([]);
  const [total, setTotal] = useState(0);
  const [status, setStatus] = useState("loading");
  const [loadingMore, setLoadingMore] = useState(false);
  const [moreError, setMoreError] = useState(false);
  const requestRef = useRef(null);

  const categories = [
    "Semua",
    "Kegiatan",
    "Kemandirian",
    "Sinergi",
    "Pengumuman",
    "Kebijakan",
  ];

  const loadArticles = useCallback((category, offset) => {
    requestRef.current?.abort();
    const controller = new AbortController();
    requestRef.current = controller;

    if (offset === 0) {
      setStatus("loading");
      setArticles([]);
    } else {
      setLoadingMore(true);
    }
    setMoreError(false);

    const query = new URLSearchParams({ limit: PAGE_SIZE, offset });
    if (category !== "Semua") query.set("kategori", category);

    fetch(`/api/berita.php?${query}`, { signal: controller.signal })
      .then((res) => res.json())
      .then((res) => {
        if (!res?.success || !Array.isArray(res.data)) throw new Error("Respons tidak valid");
        setArticles((previous) => {
          if (offset === 0) return res.data;
          const known = new Set(previous.map((item) => item.id));
          return [...previous, ...res.data.filter((item) => !known.has(item.id))];
        });
        setTotal(res.total ?? res.data.length);
        setStatus("ready");
      })
      .catch((err) => {
        if (err.name === "AbortError") return;
        if (offset === 0) setStatus("error");
        else setMoreError(true);
      })
      .finally(() => {
        if (requestRef.current === controller) setLoadingMore(false);
      });
  }, []);

  useEffect(() => {
    loadArticles(activeCategory, 0);
    return () => requestRef.current?.abort();
  }, [activeCategory, loadArticles]);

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

  const featuredArticle = articles[0] || null;
  const gridArticles = articles.slice(1);

  return (
    <div className="w-full bg-[#F8F6F1] font-sans text-[#22262E] min-h-screen">
      {/* Hero Section */}
      <section className="relative bg-[#0A1E42] text-white overflow-hidden py-14 sm:py-16 md:py-24 border-b border-[#061530]">
        <div className="absolute inset-0 opacity-[0.07] pointer-events-none z-0">
          <svg className="w-full h-full" xmlns="http://www.w3.org/2000/svg">
            <defs>
              <pattern
                id="kawung-news-pattern"
                width="48"
                height="48"
                patternUnits="userSpaceOnUse"
              >
                <circle
                  cx="24"
                  cy="24"
                  r="16"
                  fill="none"
                  stroke="#B8901F"
                  strokeWidth="1.2"
                />
                <circle
                  cx="0"
                  cy="0"
                  r="16"
                  fill="none"
                  stroke="#B8901F"
                  strokeWidth="1.2"
                />
                <circle
                  cx="48"
                  cy="0"
                  r="16"
                  fill="none"
                  stroke="#B8901F"
                  strokeWidth="1.2"
                />
                <circle
                  cx="0"
                  cy="48"
                  r="16"
                  fill="none"
                  stroke="#B8901F"
                  strokeWidth="1.2"
                />
                <circle
                  cx="48"
                  cy="48"
                  r="16"
                  fill="none"
                  stroke="#B8901F"
                  strokeWidth="1.2"
                />
                <circle cx="24" cy="24" r="2.5" fill="#E8C766" />
                <circle cx="0" cy="0" r="2.5" fill="#E8C766" />
                <circle cx="48" cy="0" r="2.5" fill="#E8C766" />
                <circle cx="0" cy="48" r="2.5" fill="#E8C766" />
                <circle cx="48" cy="48" r="2.5" fill="#E8C766" />
              </pattern>
            </defs>
            <rect width="100%" height="100%" fill="url(#kawung-news-pattern)" />
          </svg>
        </div>

        {/* Hero Content */}
        <div className="relative z-10 max-w-7xl mx-auto px-4 sm:px-6 md:px-12 lg:px-16 text-center">
          <span className="font-sans text-xs md:text-sm font-semibold tracking-[0.2em] text-[#E8C766] uppercase mb-2 block">
            PUBLIKASI &amp; DOKUMENTASI
          </span>
          <h1 className="text-2xl sm:text-4xl md:text-5xl lg:text-6xl font-bold text-white leading-[1.2] tracking-tight mb-3 sm:mb-4">
            Berita &amp; Informasi Terkini
          </h1>
          <p className="font-sans text-xs sm:text-base md:text-lg text-white/80 max-w-2xl mx-auto leading-relaxed">
            Ikuti perkembangan kegiatan pembimbingan, program kemandirian klien,
            sinergi aparat penegak hukum, dan kebijakan pelayanan di lingkungan
            Bapas Kelas I Jakarta Timur/Utara.
          </p>
        </div>
      </section>

      {/* Main Content Area */}
      <div className="max-w-7xl mx-auto px-4 sm:px-6 md:px-12 lg:px-16 py-10 sm:py-14">
        {/* Responsive Category Filters */}
        <div className="flex flex-wrap items-center justify-center gap-2 sm:gap-2.5 mb-10 sm:mb-12">
          {categories.map((cat) => {
            const isActive = activeCategory === cat;
            return (
              <button
                key={cat}
                onClick={() => setActiveCategory(cat)}
                className={`px-4 sm:px-5 py-2 sm:py-2.5 rounded-full text-xs font-semibold transition-all duration-200 ${
                  isActive
                    ? "bg-[#B8901F] text-[#0A1E42] shadow-sm font-bold scale-[1.02]"
                    : "bg-white border border-[#E5E0D8] text-[#0A1E42] hover:bg-[#B8901F]/10 hover:border-[#B8901F]/40"
                }`}
              >
                {cat}
              </button>
            );
          })}
        </div>

        {/* Featured Main Article */}
        {featuredArticle && (
            <div className="mb-10 sm:mb-14">
              <div className="mb-3">
                <span className="font-sans text-xs font-semibold tracking-[0.2em] text-[#B8901F] uppercase block">
                  UTAMA &amp; TERBARU
                </span>
              </div>

              <Link
                to={`/berita/${featuredArticle.slug || featuredArticle.id}`}
                className="block bg-white border border-[#E5E0D8] hover:border-[#B8901F] rounded-xl overflow-hidden shadow-xs hover:shadow-md transition-all duration-300 group hover:-translate-y-0.5"
              >
                <div className="grid grid-cols-1 lg:grid-cols-12 items-stretch">
                  {/* Featured Photo */}
                  <div className="lg:col-span-6 relative aspect-[16/10] lg:aspect-auto overflow-hidden bg-[#0A1E42]/5 min-h-[220px] sm:min-h-[280px]">
                    <img
                      src={
                        featuredArticle.foto_path ||
                        "https://images.unsplash.com/photo-1573496359142-b8d87734a5a2?q=80&w=1000&auto=format&fit=crop"
                      }
                      alt={featuredArticle.judul}
                      className="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500"
                    />
                    <div className="absolute top-3.5 left-3.5 bg-[#B8901F] text-[#0A1E42] font-bold text-[11px] uppercase tracking-wider px-2.5 py-1 rounded-[6px] shadow-sm">
                      {featuredArticle.kategori}
                    </div>
                  </div>

                  {/* Featured Content */}
                  <div className="lg:col-span-6 p-5 sm:p-8 lg:p-10 flex flex-col justify-between space-y-4 sm:space-y-6">
                    <div className="space-y-3 sm:space-y-4">
                      <div className="flex items-center gap-1.5 text-[11px] text-[#22262E]/60 font-medium">
                        <span className="material-symbols-outlined text-xs text-[#B8901F]">
                          calendar_today
                        </span>
                        <span>{formatDate(featuredArticle.tanggal)}</span>
                      </div>

                      <h2 className="text-lg sm:text-2xl lg:text-3xl font-bold text-[#0A1E42] group-hover:text-[#B8901F] transition-colors duration-300 leading-snug text-left">
                        {featuredArticle.judul}
                      </h2>

                      <p className="font-sans text-xs sm:text-sm md:text-base text-[#22262E]/80 leading-relaxed text-left line-clamp-3">
                        {featuredArticle.excerpt}
                      </p>
                    </div>

                    <div className="pt-3 border-t border-[#E5E0D8] group-hover:border-[#B8901F]/30 flex items-center justify-start">
                      <span className="text-xs sm:text-sm font-semibold text-[#0A1E42] group-hover:text-[#B8901F] inline-flex items-center gap-1.5 transition-all duration-300">
                        Baca Selengkapnya
                        <span className="material-symbols-outlined text-[16px] group-hover:translate-x-1 transition-transform duration-300">
                          arrow_forward
                        </span>
                      </span>
                    </div>
                  </div>
                </div>
              </Link>
            </div>
        )}

        {/* Section Divider */}
        <div className="mb-6 sm:mb-8 flex items-center justify-between border-b border-[#E5E0D8] pb-3">
          <h2 className="text-base sm:text-xl font-bold text-[#0A1E42]">
            {activeCategory === "Semua"
              ? "Semua Artikel Berita"
              : `Kategori: ${activeCategory}`}
          </h2>
          <span className="text-xs text-[#22262E]/60 font-medium">
            {status === "ready" ? `${total} artikel terbit` : ""}
          </span>
        </div>

        {/* Responsive Centered Flex-Wrap of Articles */}
        {status === "loading" ? (
          <StatusNotice type="loading" message="Memuat berita..." />
        ) : status === "error" ? (
          <StatusNotice
            type="error"
            message="Berita belum dapat dimuat. Periksa koneksi Anda."
            onRetry={() => loadArticles(activeCategory, 0)}
          />
        ) : articles.length === 0 ? (
          <StatusNotice
            message={
              activeCategory === "Semua"
                ? "Belum ada berita yang dipublikasikan."
                : `Belum ada artikel pada kategori ${activeCategory}.`
            }
          />
        ) : (
          <div className="flex flex-wrap justify-center gap-6 sm:gap-8">
            {gridArticles.map((item) => (
              <Link
                key={item.id}
                to={`/berita/${item.slug || item.id}`}
                className="w-full sm:w-[calc(50%-16px)] lg:w-[calc(33.333%-22px)] max-w-sm bg-white border border-[#E5E0D8] hover:border-[#B8901F] rounded-xl overflow-hidden shadow-xs hover:shadow-md transition-all duration-300 flex flex-col justify-between group hover:-translate-y-0.5"
              >
                <div>
                  {/* Photo Container */}
                  <div className="relative aspect-[16/10] overflow-hidden bg-[#0A1E42]/5">
                    <img
                      src={
                        item.foto_path ||
                        "https://images.unsplash.com/photo-1573496359142-b8d87734a5a2?q=80&w=1000&auto=format&fit=crop"
                      }
                      alt={item.judul}
                      className="w-full h-full object-cover group-hover:scale-105 transition-transform duration-500"
                    />
                    <div className="absolute top-3 left-3 bg-[#B8901F] text-[#0A1E42] font-bold text-[10px] uppercase tracking-wider px-2 py-0.5 rounded-[4px] shadow-sm">
                      {item.kategori}
                    </div>
                  </div>

                  {/* Card Content */}
                  <div className="p-4 sm:p-5 space-y-2">
                    <div className="flex items-center gap-1.5 text-[11px] text-[#22262E]/60 font-medium">
                      <span className="material-symbols-outlined text-xs text-[#B8901F]">
                        calendar_today
                      </span>
                      <span>{formatDate(item.tanggal)}</span>
                    </div>

                    <h3 className="text-sm sm:text-base font-bold text-[#0A1E42] group-hover:text-[#B8901F] transition-colors duration-300 text-left line-clamp-2 leading-snug">
                      {item.judul}
                    </h3>

                    <p className="font-sans text-xs text-[#22262E]/70 line-clamp-2 leading-relaxed text-left">
                      {item.excerpt}
                    </p>
                  </div>
                </div>

                {/* Card Footer */}
                <div className="px-4 sm:px-5 pb-4 pt-2 border-t border-[#E5E0D8]/60 flex items-center justify-between text-xs text-[#0A1E42] font-semibold group-hover:text-[#B8901F] transition-colors">
                  <span>Baca Artikel</span>
                  <span className="material-symbols-outlined text-[16px] group-hover:translate-x-1 transition-transform">
                    arrow_forward
                  </span>
                </div>
              </Link>
            ))}
          </div>
        )}

        {status === "ready" && articles.length < total && (
          <div className="mt-10 text-center space-y-2">
            {moreError && (
              <p className="text-xs text-rose-600">Gagal memuat artikel berikutnya.</p>
            )}
            <button
              type="button"
              disabled={loadingMore}
              onClick={() => loadArticles(activeCategory, articles.length)}
              className="px-6 py-2.5 rounded-lg bg-[#0A1E42] hover:bg-[#061530] disabled:opacity-50 text-white text-xs font-semibold"
            >
              {loadingMore ? "Memuat..." : "Muat Lebih Banyak"}
            </button>
          </div>
        )}
      </div>
    </div>
  );
};

export default Galeri;
