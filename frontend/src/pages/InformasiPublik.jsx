import React, { useState, useEffect } from "react";
import StatusNotice from "../components/StatusNotice";

const InformasiPublik = () => {
  const [documents, setDocuments] = useState([]);
  const [status, setStatus] = useState("loading");

  useEffect(() => {
    const controller = new AbortController();
    fetch("/api/informasi_publik.php", { signal: controller.signal })
      .then((res) => {
        if (!res.ok) throw new Error("Gagal mengambil data");
        return res.json();
      })
      .then((res) => {
        if (!res?.success || !Array.isArray(res.data)) throw new Error("Respons tidak valid");
        setDocuments(res.data);
        setStatus("ready");
      })
      .catch((err) => {
        if (err.name !== "AbortError") setStatus("error");
      });

    return () => controller.abort();
  }, []);

  const getFormatIcon = (type) => {
    const t = (type || "pdf").toLowerCase();
    if (t === "pdf") {
      return {
        bg: "bg-red-100 text-red-600",
        icon: "picture_as_pdf",
      };
    }
    if (t === "doc" || t === "docx") {
      return {
        bg: "bg-blue-100 text-blue-600",
        icon: "description",
      };
    }
    if (t === "xls" || t === "xlsx") {
      return {
        bg: "bg-emerald-100 text-emerald-600",
        icon: "table_view",
      };
    }
    return {
      bg: "bg-slate-100 text-slate-600",
      icon: "article",
    };
  };

  return (
    <div className="w-full bg-neutral-light min-h-screen pb-20">
      {/* Hero Section */}
      <section className="relative bg-primary text-white pt-20 pb-28 overflow-hidden">
        <div className="absolute inset-0 bg-batik-pattern opacity-[0.03] bg-[length:40px_40px]"></div>
        <div className="max-w-7xl mx-auto px-4 md:px-16 text-center relative z-10">
          <h1 className="text-3xl md:text-5xl font-extrabold mb-4">
            Informasi Publik &amp; PPID
          </h1>
          <p className="text-sm md:text-lg max-w-2xl mx-auto text-white/80 leading-relaxed">
            Akses keterbukaan informasi publik, regulasi kedinasan, maklumat
            pelayanan, serta laporan kinerja berkala Bapas Kelas I Jakarta
            Timur/Utara.
          </p>
        </div>
      </section>

      {/* Content Container */}
      <div className="max-w-7xl mx-auto px-4 md:px-16 -mt-10 relative z-20 space-y-12">
        <div className="bg-white border border-border-subtle rounded-xl p-8 shadow-md relative overflow-hidden">
          <div className="absolute top-0 left-0 w-2 h-full bg-secondary"></div>
          <div className="space-y-4">
            <span className="text-xs font-bold text-secondary uppercase tracking-widest flex items-center gap-1">
              <span className="material-symbols-outlined text-sm">
                verified_user
              </span>{" "}
              Komitmen Pelayanan
            </span>
            <h2 className="text-xl md:text-2xl font-bold text-primary">
              Maklumat Pelayanan
            </h2>
            <p className="text-sm md:text-lg text-neutral-dark/85 leading-relaxed italic text-justify font-medium">
              "Kami sanggup menyelenggarakan pelayanan sesuai standar pelayanan
              yang telah ditetapkan dan apabila tidak menepati janji kami, kami
              siap menerima sanksi sesuai peraturan perundang-undangan yang
              berlaku."
            </p>
          </div>
        </div>

        {/* Downloadable Documents Grid */}
        <div className="space-y-6">
          <h3 className="text-lg md:text-xl font-bold text-primary flex items-center gap-2">
            <span className="material-symbols-outlined text-secondary">
              download
            </span>{" "}
            Dokumen &amp; Laporan Kedinasan
          </h3>

          {documents.length === 0 && (
            <StatusNotice
              type={status === "ready" ? "empty" : status}
              message={
                status === "loading"
                  ? "Memuat dokumen..."
                  : status === "error"
                    ? "Daftar dokumen belum dapat dimuat. Silakan muat ulang halaman."
                    : "Belum ada dokumen yang dipublikasikan."
              }
            />
          )}

          <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
            {documents.map((doc, index) => {
              const iconMeta = getFormatIcon(doc.type);
              return (
                <div
                  key={doc.id || index}
                  className="bg-white border border-border-subtle p-5 rounded-xl shadow-sm hover:shadow-md transition-shadow flex items-center justify-between gap-4"
                >
                  <div className="flex items-center gap-3 min-w-0">
                    <span className={`w-10 h-10 rounded-lg ${iconMeta.bg} flex items-center justify-center shrink-0`}>
                      <span className="material-symbols-outlined text-lg">
                        {iconMeta.icon}
                      </span>
                    </span>
                    <div className="min-w-0">
                      <h4 className="text-xs md:text-sm font-bold text-primary line-clamp-1">
                        {doc.name || doc.judul}
                      </h4>
                      <p className="text-[11px] text-neutral-dark/60 mt-1">
                        Format: {doc.type || "PDF"}
                        {doc.size ? ` | Ukuran: ${doc.size}` : ""}
                      </p>
                    </div>
                  </div>

                  {doc.download_url ? (
                    <a
                      href={doc.download_url}
                      target="_blank"
                      rel="noopener noreferrer"
                      className="px-4 py-2 border border-primary text-primary hover:bg-primary hover:text-white rounded-lg text-xs font-bold transition-all shrink-0 flex items-center gap-1"
                    >
                      Unduh{" "}
                      <span className="material-symbols-outlined text-xs">
                        download
                      </span>
                    </a>
                  ) : (
                    <span className="px-3 py-2 border border-border-subtle text-neutral-dark/50 rounded-lg text-[11px] font-semibold shrink-0">
                      Berkas belum tersedia
                    </span>
                  )}
                </div>
              );
            })}
          </div>
        </div>
      </div>
    </div>
  );
};

export default InformasiPublik;
