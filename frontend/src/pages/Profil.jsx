import React, { useState, useEffect } from "react";
import { normalizeNewlines, splitParagraphs } from "../utils/markdown";

const Profil = () => {
  const [pejabatList, setPejabatList] = useState([]);
  const [content, setContent] = useState({
    profil_sejarah:
      "Balai Pemasyarakatan (Bapas) Kelas I Jakarta Timur/Utara memiliki sejarah panjang dalam pengabdiannya pada sistem peradilan pidana di Indonesia. Berdiri sejak tahun 1980, institusi ini awalnya dibentuk untuk menjawab kebutuhan akan pembimbingan kemasyarakatan yang terstruktur di wilayah administratif Jakarta Timur dan Jakarta Utara.\n\nSeiring berjalannya waktu dan transformasi sistem hukum pidana di Indonesia-khususnya dengan diberlakukannya UU No. 22 Tahun 2022 tentang Pemasyarakatan serta UU No. 11 Tahun 2012 tentang Sistem Peradilan Pidana Anak-peran Bapas semakin strategis.",
    profil_sejarah_gambar: null,
    profil_visi_gambar: null,
    profil_visi:
      "Mewujudkan Balai Pemasyarakatan Kelas I Jakarta Timur/Utara yang Profesional, Akuntabel, Sinergi, Transparan, dan Inovatif (PASTI) dalam Memberikan Pelayanan Hukum dan Hak Asasi Manusia di Bidang Pembimbingan Kemasyarakatan.",
    profil_misi:
      "1. Menyelenggarakan Penelitian Kemasyarakatan (Litmas) yang berkualitas, objektif, dan tepat waktu.\n2. Melaksanakan Pendampingan, Pembimbingan, dan Pengawasan yang humanis dan berkelanjutan bagi klien pemasyarakatan.\n3. Meningkatkan sinergi dengan Aparat Penegak Hukum (APH) dan Kelompok Masyarakat Peduli Pemasyarakatan (Pokmas Lipas).\n4. Mengembangkan kapasitas Sumber Daya Manusia (SDM) dan pemanfaatan teknologi informasi dalam pelayanan publik.",
    profil_tugas_fungsi:
      "Berdasarkan regulasi resmi pemasyarakatan, Bapas bertugas menyelenggarakan pembimbingan, pendampingan, pengawasan klien, serta pembuatan litmas peradilan dan integrasi sosial.",
    profil_wilayah_kerja:
      "Wilayah kerja Bapas Kelas I Jakarta Timur/Utara mencakup seluruh wilayah administratif Kota Jakarta Timur dan Kota Jakarta Utara.",
  });

  useEffect(() => {
    const controller = new AbortController();

    // Fetch dynamic content text & image
    fetch("/api/konten.php?halaman=profil", { signal: controller.signal })
      .then((res) => res.json())
      .then((res) => {
        if (res && res.success && res.data) {
          setContent((prev) => ({ ...prev, ...res.data }));
        }
      })
      .catch((err) => {
        if (err.name !== "AbortError") {
          console.warn("Gagal memuat profil konten:", err);
        }
      });

    // Fetch dynamic officials
    fetch("/api/pejabat.php", { signal: controller.signal })
      .then((res) => res.json())
      .then((res) => {
        if (
          res &&
          res.success &&
          Array.isArray(res.data) &&
          res.data.length > 0
        ) {
          setPejabatList(res.data);
        }
      })
      .catch((err) => {
        if (err.name !== "AbortError") {
          console.warn("Gagal memuat daftar pejabat:", err);
        }
      });

    return () => controller.abort();
  }, []);

  const misiPoints = normalizeNewlines(content.profil_misi)
    .split("\n")
    .map((line) => line.replace(/^\d+[\.\)]\s*/, "").trim())
    .filter(Boolean);

  return (
    <div className="w-full bg-neutral-light min-h-screen">
      {/* Hero Section */}
      <section className="relative bg-primary text-white pt-14 sm:pt-20 pb-20 sm:pb-28 overflow-hidden">
        <div className="absolute inset-0 bg-batik-pattern opacity-[0.03] bg-[length:40px_40px]"></div>
        <div className="max-w-7xl mx-auto px-4 sm:px-6 md:px-12 lg:px-16 text-center relative z-10">
          <span className="text-secondary-fixed text-xs font-bold tracking-widest uppercase mb-2 block">
            Tentang Kami
          </span>
          <h1 className="text-2xl sm:text-4xl md:text-5xl font-extrabold mb-3 sm:mb-4">
            Profil Institusi
          </h1>
          <p className="text-xs sm:text-base md:text-lg max-w-2xl mx-auto text-white/80 leading-relaxed">
            Mengenal lebih dekat Balai Pemasyarakatan Kelas I Jakarta Timur/Utara
            dalam menjalankan tugas pembimbingan kemasyarakatan yang humanis dan
            akuntabel.
          </p>
        </div>
      </section>

      {/* Sejarah Singkat with Dynamic Photo */}
      <section className="py-12 sm:py-16 md:py-20 bg-white border-b border-border-subtle -mt-8 sm:-mt-10 relative z-20 rounded-t-[24px] sm:rounded-t-[32px]">
        <div className="max-w-7xl mx-auto px-4 sm:px-6 md:px-12 lg:px-16">
          <div className="grid grid-cols-1 lg:grid-cols-2 gap-8 lg:gap-12 items-center">
            {/* Left Column: Text */}
            <div className="space-y-4 sm:space-y-6">

              <h2 className="text-xl sm:text-3xl md:text-4xl font-extrabold text-primary leading-tight">
                Dedikasi Membimbing, <br className="hidden sm:block" />
                Membangun Kemandirian
              </h2>
              <div className="space-y-3 sm:space-y-4 text-xs sm:text-sm md:text-base text-neutral-dark/80 leading-relaxed text-justify">
                {splitParagraphs(content.profil_sejarah).map((para, idx) => (
                  <p key={idx}>{para}</p>
                ))}
              </div>
            </div>

            {/* Right Column: Dynamic Image or Fallback Placeholder */}
            <div className="relative bg-neutral-light p-3 sm:p-4 rounded-xl shadow-xs border border-border-subtle">
              <div className="aspect-[4/3] rounded-lg overflow-hidden flex flex-col items-center justify-center bg-primary/10">
                {content.profil_sejarah_gambar ? (
                  <img
                    src={content.profil_sejarah_gambar}
                    alt="Sejarah & Kedudukan Bapas"
                    loading="lazy"
                    decoding="async"
                    width="600"
                    height="450"
                    className="w-full h-full object-cover object-center rounded-lg shadow-inner"
                  />
                ) : (
                  <div className="p-4 sm:p-6 text-center flex flex-col items-center justify-center">
                    <span className="material-symbols-outlined text-5xl sm:text-6xl text-primary/35 mb-3">
                      history_edu
                    </span>
                    <h4 className="text-primary font-bold text-base sm:text-lg mb-1.5">
                      Nilai Historis &amp; Pengabdian
                    </h4>
                    <p className="text-xs text-neutral-dark/70 max-w-xs leading-relaxed">
                      Menjaga warisan integritas pelayanan hukum dan kemasyarakatan
                      sejak 1980 di wilayah Jakarta Timur dan Jakarta Utara.
                    </p>
                  </div>
                )}
              </div>
            </div>
          </div>
        </div>
      </section>

      <section
        aria-labelledby="visi-misi-heading"
        className="bg-primary text-white"
      >
        <h2 id="visi-misi-heading" className="sr-only">
          Visi &amp; Misi
        </h2>
        <div className="grid grid-cols-1 lg:grid-cols-2">
          {/* Visi: di atas foto gedung kantor */}
          <div className="relative min-h-[440px] sm:min-h-[520px] lg:min-h-[640px] flex items-end">
            <div
              aria-hidden="true"
              className="hidden lg:block absolute inset-0 bg-secondary-fixed [clip-path:polygon(0_0,100%_0,90%_100%,0_100%)]"
            ></div>
            <div className="absolute inset-0 lg:[clip-path:polygon(0_0,calc(100%_-_5px)_0,calc(90%_-_5px)_100%,0_100%)]">
              <img
                src={content.profil_visi_gambar || "/IMG_9379.webp"}
                alt="Gedung Balai Pemasyarakatan Kelas I Jakarta Timur/Utara"
                loading="lazy"
                decoding="async"
                className="absolute inset-0 w-full h-full object-cover object-[50%_30%]"
              />
              <div className="absolute inset-0 bg-gradient-to-t from-primary via-primary/80 to-primary/20"></div>
              <div className="absolute inset-x-0 top-0 h-2/5 bg-gradient-to-b from-primary via-primary/60 to-transparent"></div>
            </div>
            <div
              aria-hidden="true"
              className="lg:hidden absolute bottom-0 left-4 right-4 sm:left-6 sm:right-6 md:left-12 md:right-12 h-px bg-secondary-fixed/50"
            ></div>
            <div className="relative w-full px-4 sm:px-6 md:px-12 lg:pl-16 lg:pr-28 pb-10 sm:pb-12 lg:pb-16 pt-40">
              <h3 className="text-3xl sm:text-4xl font-bold tracking-tight">
                Visi
              </h3>
              <div className="w-12 h-[3px] bg-secondary-fixed mt-3 mb-5"></div>
              <p className="text-base sm:text-lg md:text-xl font-medium leading-relaxed text-white/95 max-w-xl">
                {content.profil_visi}
              </p>
            </div>
          </div>

          {/* Misi */}
          <div className="px-4 sm:px-6 md:px-12 lg:px-16 py-12 sm:py-14 lg:py-16 flex flex-col justify-center">
            <h3 className="text-3xl sm:text-4xl font-bold tracking-tight">
              Misi
            </h3>
            <div className="w-12 h-[3px] bg-secondary-fixed mt-3 mb-2"></div>
            <ol className="divide-y divide-white/10 max-w-xl">
              {misiPoints.map((pt, idx) => (
                <li key={idx} className="flex gap-4 sm:gap-6 py-5 sm:py-6">
                  <span className="shrink-0 w-7 text-xl sm:text-2xl font-bold text-secondary-fixed tabular-nums leading-tight">
                    {idx + 1}
                  </span>
                  <p className="text-sm sm:text-base text-white/85 leading-relaxed">
                    {pt}
                  </p>
                </li>
              ))}
            </ol>
          </div>
        </div>
      </section>

      <section className="py-12 sm:py-16 md:py-20 bg-white">
        <div className="max-w-7xl mx-auto px-4 sm:px-6 md:px-12 lg:px-16">
          <div className="text-center mb-8 sm:mb-12 md:mb-16">
            <h2 className="text-2xl sm:text-3xl md:text-4xl font-extrabold text-primary">
              Profil Pimpinan
            </h2>
            <p className="text-xs sm:text-sm md:text-base mt-2 text-neutral-dark/70 max-w-2xl mx-auto">
              Dedikasi kepemimpinan dalam mewujudkan pelayanan prima
              pemasyarakatan.
            </p>
          </div>

          <div className="flex flex-wrap justify-center gap-6 max-w-6xl mx-auto">
            {pejabatList.map((p) => (
              <div
                key={p.id}
                className="w-full sm:w-[260px] md:w-[270px] max-w-[280px] flex-shrink-0 flex flex-col items-center group text-center bg-[#FAFBFC] p-4 rounded-xl border border-border-subtle hover:border-secondary transition-all shadow-xs"
              >
                <div className="w-36 h-44 sm:w-44 sm:h-56 bg-neutral-light rounded-lg overflow-hidden mb-3 shadow-xs border border-border-subtle p-1.5 flex items-center justify-center">
                  {p.foto_path ? (
                    <img
                      src={p.foto_path}
                      alt={p.nama}
                      loading="lazy"
                      decoding="async"
                      width="200"
                      height="250"
                      className="w-full h-full object-cover rounded-md group-hover:scale-105 transition-transform duration-300"
                    />
                  ) : (
                    <div className="w-full h-full bg-[#0A1E42]/10 rounded-md flex items-center justify-center">
                      <span className="material-symbols-outlined text-4xl text-[#0A1E42]/30">
                        person
                      </span>
                    </div>
                  )}
                </div>
                <h4 className="text-sm sm:text-base font-bold text-primary group-hover:text-secondary transition-colors">
                  {p.nama}
                </h4>
                <p className="text-[11px] sm:text-xs font-semibold text-secondary uppercase tracking-wider mt-1 max-w-xs leading-snug">
                  {p.jabatan}
                </p>
              </div>
            ))}
          </div>
        </div>
      </section>
    </div>
  );
};

export default Profil;
