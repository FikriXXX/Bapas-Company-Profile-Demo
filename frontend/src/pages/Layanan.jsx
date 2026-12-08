import React, { useState, useEffect } from "react";
import { Link } from "react-router-dom";
import StatusNotice from "../components/StatusNotice";

const Layanan = () => {
  const [layananList, setLayananList] = useState([]);
  const [selectedDetail, setSelectedDetail] = useState(null);
  const [status, setStatus] = useState("loading");

  useEffect(() => {
    const controller = new AbortController();
    fetch("/api/layanan.php", { signal: controller.signal })
      .then((res) => res.json())
      .then((res) => {
        if (!res?.success || !Array.isArray(res.data)) throw new Error("Respons tidak valid");
        setLayananList(res.data);
        setStatus("ready");
      })
      .catch((err) => {
        if (err.name !== "AbortError") setStatus("error");
      });

    return () => controller.abort();
  }, []);

  const featuredService = layananList.find((s) => Boolean(s.is_featured)) || layananList[0];
  const orderedServices = featuredService
    ? [featuredService, ...layananList.filter((s) => s.id !== featuredService.id)]
    : [];
  const activeService =
    orderedServices.find((s) => s.id === selectedDetail) || featuredService;

  // Buka layanan yang sesuai bila halaman dibuka lewat tautan
  useEffect(() => {
    const slug = window.location.hash.replace("#", "");
    if (!slug) return;
    const match = layananList.find((s) => s.slug === slug);
    if (match) {
      setSelectedDetail(match.id);
      // Daftar baru ada setelah data dimuat, jadi gulir secara manual
      requestAnimationFrame(() => document.getElementById(slug)?.scrollIntoView());
    }
  }, [layananList]);

  const renderDetail = (svc) => (
    <>
      <p className="text-base md:text-lg font-medium leading-relaxed text-white/95">
        {svc.deskripsi_singkat}
      </p>
      {svc.konten_detail && (
        <p className="mt-5 pt-5 border-t border-white/15 text-sm md:text-base text-white/80 leading-relaxed whitespace-pre-line">
          {svc.konten_detail}
        </p>
      )}
      {svc.slug?.includes("litmas") && (
        <Link
          to="/detail-alur"
          className="inline-flex items-center gap-1.5 mt-5 text-sm font-semibold text-[#E8C766] hover:underline"
        >
          Lihat alur layanan Litmas
          <span className="material-symbols-outlined text-[16px]">arrow_forward</span>
        </Link>
      )}
    </>
  );

  return (
    <div className="w-full bg-[#F8F6F1] font-sans text-[#22262E] min-h-screen">
      {/* Hero Section */}
      <section className="relative bg-[#0A1E42] text-white overflow-hidden py-16 md:py-24 border-b border-[#061530]">
        <div
          className="absolute inset-0 bg-cover bg-center pointer-events-none"
          style={{ backgroundImage: "url('/IMG_9379.webp')" }}
        ></div>
        {/* Gradient Overlay for high contrast and readability */}
        <div className="absolute inset-0 bg-gradient-to-r from-[#0A1E42]/95 via-[#0A1E42]/85 to-[#061530]/80 z-0"></div>
        {/* Subtle Batik Overlay */}
        <div className="absolute inset-0 bg-batik-pattern opacity-[0.03] bg-[length:40px_40px] z-0 pointer-events-none"></div>

        {/* Hero Content Container */}
        <div className="relative z-10 max-w-7xl mx-auto px-4 md:px-12 lg:px-16">
          <div className="grid grid-cols-1 lg:grid-cols-12 gap-12 lg:gap-16 items-center">
            <div className="lg:col-span-7 space-y-6">
              <span className="font-sans text-xs md:text-sm font-semibold tracking-[0.2em] text-[#E8C766] uppercase block">
                FOKUS KAMI
              </span>
              <h1 className="text-3xl sm:text-4xl md:text-5xl lg:text-6xl font-bold text-white leading-[1.15] tracking-tight">
                Layanan Resmi Bapas
              </h1>
              <p className="font-sans text-sm md:text-base text-white/80 leading-relaxed text-left max-w-xl">
                Komitmen kami dalam menyelenggarakan bimbingan kemasyarakatan,
                pendampingan hukum anak, dan pengawasan terpadu secara
                profesional dan humanis di bawah naungan Kementerian Imigrasi
                dan Pemasyarakatan (Kemenimipas).
              </p>
              <div className="pt-2">
                <a
                  href="#daftar-layanan"
                  className="inline-flex items-center gap-2 bg-[#B8901F] hover:bg-[#E8C766] text-[#061530] px-7 py-3.5 rounded-[12px] font-semibold text-sm transition-all duration-200 shadow-md active:scale-[0.98]"
                >
                  Jelajahi Layanan
                  <span className="material-symbols-outlined text-[18px]">
                    arrow_downward
                  </span>
                </a>
              </div>
            </div>
          </div>
        </div>
      </section>

      <section
        className="max-w-7xl mx-auto px-4 md:px-12 lg:px-16 py-16 md:py-24"
        id="daftar-layanan"
      >
        {/* Section Header */}
        <div className="mb-10 md:mb-14">
          <span className="font-sans text-xs md:text-sm font-semibold tracking-[0.2em] text-[#B8901F] uppercase block mb-2">
            PROGRAM &amp; PENUGASAN RESMI
          </span>
          <h2 className="text-3xl md:text-4xl font-bold text-[#0A1E42] mb-4">
            Daftar Layanan Utama
          </h2>
          <p className="font-sans text-sm md:text-base text-[#22262E]/75 max-w-2xl text-left leading-relaxed">
            Kami menyediakan program layanan resmi yang dirancang komprehensif untuk
            mendampingi klien pemasyarakatan dan mendukung kelancaran penegakan
            hukum peradilan pidana di Indonesia.
          </p>
        </div>

        {!activeService ? (
          <StatusNotice
            type={status === "ready" ? "empty" : status}
            message={
              status === "loading"
                ? "Memuat daftar layanan..."
                : status === "error"
                  ? "Daftar layanan belum dapat dimuat. Silakan muat ulang halaman."
                  : "Daftar layanan belum tersedia."
            }
          />
        ) : (
        <div className="grid grid-cols-1 lg:grid-cols-12 gap-8 lg:gap-12 items-start">
          {/* Indeks layanan */}
          <ol className="lg:col-span-5 border-t-2 border-[#0A1E42]">
            {orderedServices.map((svc, idx) => {
              const isActive = svc.id === activeService.id;
              const isFeatured = svc.id === featuredService.id;
              return (
                <li
                  key={svc.id}
                  id={svc.slug}
                  className="border-b border-[#E5E0D8] scroll-mt-24"
                >
                  <button
                    type="button"
                    aria-expanded={isActive}
                    aria-controls={`detail-layanan-${svc.id}`}
                    onClick={() => setSelectedDetail(svc.id)}
                    className={`relative w-full text-left flex items-start gap-4 sm:gap-5 py-5 sm:py-6 pl-4 sm:pl-5 pr-3 transition-colors duration-200 focus:outline-none focus-visible:ring-2 focus-visible:ring-[#B8901F] ${
                      isActive ? "bg-white" : "hover:bg-white/60"
                    }`}
                  >
                    <span
                      className={`absolute left-0 top-0 bottom-0 w-[3px] transition-colors duration-200 ${
                        isActive ? "bg-[#B8901F]" : "bg-transparent"
                      }`}
                    ></span>
                    <span
                      className={`shrink-0 w-8 text-lg sm:text-xl font-bold tabular-nums leading-tight ${
                        isActive ? "text-[#B8901F]" : "text-[#0A1E42]/35"
                      }`}
                    >
                      {String(idx + 1).padStart(2, "0")}
                    </span>
                    <span className="flex-1 min-w-0">
                      {isFeatured && (
                        <span className="block text-[11px] font-semibold uppercase tracking-[0.18em] text-[#B8901F] mb-1">
                          Layanan Unggulan
                        </span>
                      )}
                      <span className="block text-base sm:text-lg font-bold text-[#0A1E42] leading-snug">
                        {svc.judul}
                      </span>
                      {!isActive && (
                        <span className="block text-xs sm:text-sm text-[#22262E]/65 leading-relaxed mt-1 lg:hidden">
                          {svc.deskripsi_singkat}
                        </span>
                      )}
                    </span>
                    <span
                      className={`material-symbols-outlined shrink-0 text-xl mt-0.5 transition-transform duration-200 ${
                        isActive
                          ? "text-[#B8901F] rotate-180 lg:rotate-0"
                          : "text-[#0A1E42]/30"
                      }`}
                    >
                      <span className="lg:hidden">expand_more</span>
                      <span className="hidden lg:inline">arrow_forward</span>
                    </span>
                  </button>

                  {isActive && (
                    <div className="lg:hidden bg-[#0A1E42] text-white px-5 py-6 animate-fade-in">
                      {renderDetail(svc)}
                    </div>
                  )}
                </li>
              );
            })}
          </ol>

          {/* Panel detail (desktop) */}
          <div
            id={`detail-layanan-${activeService.id}`}
            className="hidden lg:block lg:col-span-7 lg:sticky lg:top-28 bg-[#0A1E42] text-white"
          >
            <div key={activeService.id} className="p-10 xl:p-12 animate-fade-in">
              <div className="flex items-start justify-between gap-6">
                <span className="text-5xl xl:text-6xl font-bold text-[#E8C766] tabular-nums leading-none">
                  {String(
                    orderedServices.findIndex((s) => s.id === activeService.id) + 1
                  ).padStart(2, "0")}
                </span>
                <span className="material-symbols-outlined text-4xl text-white/40">
                  {activeService.icon_name}
                </span>
              </div>
              <h3 className="text-2xl xl:text-3xl font-bold tracking-tight leading-tight mt-8">
                {activeService.judul}
              </h3>
              <div className="w-12 h-[3px] bg-[#E8C766] mt-4 mb-6"></div>
              {renderDetail(activeService)}
            </div>
          </div>
        </div>
        )}
      </section>
    </div>
  );
};

export default Layanan;
