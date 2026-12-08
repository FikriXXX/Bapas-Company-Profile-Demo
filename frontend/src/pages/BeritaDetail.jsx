import React, { useState, useEffect } from "react";
import { useParams, Link } from "react-router-dom";
import { parseMarkdownBlocks } from "../utils/markdown";

const renderMarkdownContent = (content) => {
  if (!content) return null;

  return parseMarkdownBlocks(content).map((block, idx) => {
    if (block.type === "h2") {
      return (
        <h2
          key={idx}
          className="text-xl sm:text-2xl md:text-3xl font-bold text-[#0A1E42] mt-6 sm:mt-8 mb-3 sm:mb-4 leading-tight"
        >
          {block.text}
        </h2>
      );
    }

    if (block.type === "h3") {
      return (
        <h3
          key={idx}
          className="text-lg sm:text-xl md:text-2xl font-bold text-[#0A1E42] mt-5 sm:mt-6 mb-2.5 sm:mb-3 leading-tight"
        >
          {block.text}
        </h3>
      );
    }

    if (block.type === "quote") {
      return (
        <blockquote
          key={idx}
          className="p-4 sm:p-5 my-5 sm:my-6 bg-white border-l-4 border-[#B8901F] rounded-r-lg shadow-xs text-slate-700 italic font-medium leading-relaxed text-xs sm:text-sm md:text-base"
        >
          {parseInlineStyles(block.items.join(" "))}
        </blockquote>
      );
    }

    if (block.type === "ul" || block.type === "ol") {
      const List = block.type;
      return (
        <List
          key={idx}
          className={`space-y-2 my-4 pl-5 text-slate-800 leading-relaxed ${
            block.type === "ul" ? "list-disc" : "list-decimal"
          }`}
        >
          {block.items.map((it, i) => (
            <li key={i} className="text-xs sm:text-sm md:text-base">{parseInlineStyles(it)}</li>
          ))}
        </List>
      );
    }

    return (
      <p key={idx} className="text-xs sm:text-sm md:text-base text-slate-800 leading-relaxed text-justify mb-4">
        {parseInlineStyles(block.text)}
      </p>
    );
  });
};

const parseInlineStyles = (text) => {
  if (!text) return "";
  const parts = [];
  const regex = /(\*\*.*?\*\*|\*.*?\*)/g;
  let lastIndex = 0;
  let match;

  while ((match = regex.exec(text)) !== null) {
    if (match.index > lastIndex) {
      parts.push(text.substring(lastIndex, match.index));
    }
    const token = match[0];
    if (token.startsWith("**") && token.endsWith("**")) {
      parts.push(
        <strong key={match.index} className="font-bold text-[#0A1E42]">
          {token.slice(2, -2)}
        </strong>
      );
    } else if (token.startsWith("*") && token.endsWith("*")) {
      parts.push(
        <em key={match.index} className="italic font-medium text-slate-900">
          {token.slice(1, -1)}
        </em>
      );
    }
    lastIndex = regex.lastIndex;
  }

  if (lastIndex < text.length) {
    parts.push(text.substring(lastIndex));
  }

  return parts.length > 0 ? parts : text;
};

const BeritaDetail = () => {
  const { slug } = useParams();
  const [article, setArticle] = useState(null);
  const [related, setRelated] = useState([]);
  const [loading, setLoading] = useState(true);
  const [copied, setCopied] = useState(false);

  useEffect(() => {
    window.scrollTo({ top: 0, behavior: "smooth" });
    setLoading(true);

    const controller = new AbortController();
    fetch(`/api/berita.php?slug=${encodeURIComponent(slug)}`, { signal: controller.signal })
      .then((res) => res.json())
      .then((res) => {
        if (res && res.success && res.data) {
          setArticle(res.data);
          setRelated(res.related || []);
        } else {
          setArticle(null);
        }
      })
      .catch((err) => {
        if (err.name !== "AbortError") setArticle(null);
      })
      .finally(() => {
        if (!controller.signal.aborted) setLoading(false);
      });

    // Respons artikel sebelumnya tidak boleh menimpa artikel yang baru dibuka
    return () => controller.abort();
  }, [slug]);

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

  const handleCopyLink = () => {
    navigator.clipboard.writeText(window.location.href);
    setCopied(true);
    setTimeout(() => setCopied(false), 2000);
  };

  const handleShareWA = () => {
    const url = encodeURIComponent(window.location.href);
    const text = encodeURIComponent(
      `${article?.judul || "Berita Bapas Jakarta Timur/Utara"}\n\nBaca selengkapnya di: `
    );
    window.open(`https://api.whatsapp.com/send?text=${text}${url}`, "_blank");
  };

  const handleShareFB = () => {
    const url = encodeURIComponent(window.location.href);
    window.open(`https://www.facebook.com/sharer/sharer.php?u=${url}`, "_blank");
  };

  if (loading) {
    return (
      <div className="w-full bg-[#F8F6F1] min-h-screen py-24 flex items-center justify-center">
        <div className="text-center space-y-3">
          <span className="material-symbols-outlined text-4xl text-[#B8901F] animate-spin">
            progress_activity
          </span>
          <p className="text-sm font-semibold text-[#0A1E42]">Memuat artikel berita...</p>
        </div>
      </div>
    );
  }

  if (!article) {
    return (
      <div className="w-full bg-[#F8F6F1] min-h-screen py-24 px-4 flex items-center justify-center">
        <div className="max-w-md w-full bg-white rounded-xl border border-[#E5E0D8] p-8 text-center shadow-xs space-y-4">
          <span className="material-symbols-outlined text-5xl text-rose-400">
            error_outline
          </span>
          <h2 className="text-2xl font-bold text-[#0A1E42]">Artikel Tidak Ditemukan</h2>
          <p className="text-xs text-slate-600">
            Artikel yang Anda cari mungkin telah dihapus, dipindahkan, atau tautan tidak valid.
          </p>
          <div className="pt-2">
            <Link
              to="/galeri"
              className="inline-flex items-center gap-2 px-5 py-2.5 rounded-lg bg-[#0A1E42] text-white text-xs font-semibold hover:bg-[#061530] transition-colors"
            >
              <span className="material-symbols-outlined text-[16px]">arrow_back</span>
              <span>Kembali ke Berita</span>
            </Link>
          </div>
        </div>
      </div>
    );
  }

  return (
    <div className="w-full bg-[#F8F6F1] font-sans text-[#22262E] min-h-screen">
      <section className="bg-[#0A1E42] text-white py-6 sm:py-8 border-b border-[#061530]">
        <div className="max-w-4xl mx-auto px-4 sm:px-6 md:px-8">
          <nav className="flex flex-wrap items-center gap-1.5 sm:gap-2 text-xs text-white/70">
            <Link to="/" className="hover:text-white flex items-center gap-1">
              <span className="material-symbols-outlined text-[15px]">home</span>
              <span>Beranda</span>
            </Link>
            <span className="text-white/40">/</span>
            <Link to="/galeri" className="hover:text-white">
              Berita
            </Link>
            <span className="text-white/40">/</span>
            <span className="text-[#E8C766] font-semibold truncate max-w-[200px] sm:max-w-xs md:max-w-md">
              {article.judul}
            </span>
          </nav>
        </div>
      </section>

      <div className="max-w-4xl mx-auto px-4 sm:px-6 md:px-8 py-8 sm:py-12 space-y-6 sm:space-y-8">
        <div className="space-y-3 sm:space-y-4">
          <div className="flex flex-wrap items-center gap-2 sm:gap-3">
            <span className="px-3 py-1 rounded-[6px] text-xs font-bold uppercase tracking-wider bg-[#B8901F] text-[#0A1E42] shadow-xs">
              {article.kategori}
            </span>
            <div className="flex items-center gap-1.5 text-xs text-slate-500 font-medium">
              <span className="material-symbols-outlined text-[15px] text-[#B8901F]">
                calendar_today
              </span>
              <span>{formatDate(article.tanggal)}</span>
            </div>
            {article.author_pk && (
              <div className="flex items-center gap-1.5 text-xs text-slate-500 font-medium">
                <span className="text-slate-300">•</span>
                <span className="material-symbols-outlined text-[15px] text-[#0A1E42]">
                  person
                </span>
                <span>PK: <strong>{article.author_pk}</strong></span>
              </div>
            )}
            <div className="flex items-center gap-1 text-xs text-slate-400 font-mono ml-auto">
              <span className="material-symbols-outlined text-[14px]">visibility</span>
              <span>{article.views || 0} pembaca</span>
            </div>
          </div>

          <h1 className="text-xl sm:text-3xl md:text-4xl lg:text-5xl font-bold text-[#0A1E42] leading-[1.2] tracking-tight text-left">
            {article.judul}
          </h1>

          {article.excerpt && (
            <p className="text-sm sm:text-base md:text-lg text-slate-700 font-medium leading-relaxed border-l-4 border-[#0A1E42] pl-4 py-1 italic bg-white/60 rounded-r-lg">
              {article.excerpt}
            </p>
          )}
        </div>

        {article.foto_path && (
          <div className="relative aspect-[16/9] w-full rounded-xl overflow-hidden shadow-sm border border-[#E5E0D8] bg-slate-100">
            <img
              src={article.foto_path}
              alt={article.judul}
              className="w-full h-full object-cover object-center"
            />
          </div>
        )}

        <article className="bg-white rounded-xl border border-[#E5E0D8] p-5 sm:p-8 md:p-10 shadow-xs leading-relaxed space-y-4">
          {renderMarkdownContent(article.konten)}
        </article>

        <div className="bg-white rounded-xl border border-[#E5E0D8] p-4 sm:p-5 flex flex-col sm:flex-row items-center justify-between gap-4 shadow-xs">
          <div className="flex items-center gap-2">
            <span className="material-symbols-outlined text-[#B8901F] text-[20px]">
              share
            </span>
            <span className="text-xs font-bold text-[#0A1E42] uppercase tracking-wider">
              Bagikan Berita Ini
            </span>
          </div>

          <div className="flex flex-wrap items-center gap-2">
            <button
              onClick={handleShareWA}
              className="px-3.5 py-1.5 rounded-lg bg-[#25D366] hover:bg-[#20bd5a] text-white text-xs font-semibold flex items-center gap-1.5 transition-colors shadow-xs"
            >
              <span>WhatsApp</span>
            </button>

            <button
              onClick={handleShareFB}
              className="px-3.5 py-1.5 rounded-lg bg-[#1877F2] hover:bg-[#166fe5] text-white text-xs font-semibold flex items-center gap-1.5 transition-colors shadow-xs"
            >
              <span>Facebook</span>
            </button>

            <button
              onClick={handleCopyLink}
              className="px-3.5 py-1.5 rounded-lg border border-[#E5E0D8] hover:bg-slate-50 text-slate-700 text-xs font-semibold flex items-center gap-1.5 transition-colors"
            >
              <span className="material-symbols-outlined text-[15px]">
                {copied ? "check" : "link"}
              </span>
              <span>{copied ? "Tersalin!" : "Salin Tautan"}</span>
            </button>
          </div>
        </div>

        {related.length > 0 && (
          <div className="pt-8 border-t border-[#E5E0D8] space-y-6">
            <div className="flex items-center justify-between">
              <div>
                <span className="text-[11px] font-bold text-[#B8901F] uppercase tracking-wider block">
                  REKOMENDASI
                </span>
                <h3 className="text-xl sm:text-2xl font-bold text-[#0A1E42]">
                  Berita Terkait Lainnya
                </h3>
              </div>
              <Link
                to="/galeri"
                className="text-xs font-semibold text-[#0A1E42] hover:text-[#B8901F] flex items-center gap-1 transition-colors"
              >
                <span>Semua Berita</span>
                <span className="material-symbols-outlined text-[15px]">arrow_forward</span>
              </Link>
            </div>

            <div className="flex flex-wrap justify-center gap-4 sm:gap-6">
              {related.map((rel) => (
                <Link
                  key={rel.id}
                  to={`/berita/${rel.slug || rel.id}`}
                  className="w-full sm:w-[calc(50%-12px)] lg:w-[calc(33.333%-16px)] max-w-sm bg-white border border-[#E5E0D8] hover:border-[#B8901F] rounded-xl overflow-hidden shadow-xs hover:shadow-md transition-all duration-300 flex flex-col justify-between group hover:-translate-y-0.5"
                >
                  <div>
                    <div className="relative aspect-[16/10] overflow-hidden bg-slate-100">
                      <img
                        src={
                          rel.foto_path ||
                          "https://images.unsplash.com/photo-1573496359142-b8d87734a5a2?q=80&w=600&auto=format&fit=crop"
                        }
                        alt={rel.judul}
                        className="w-full h-full object-cover group-hover:scale-105 transition-transform duration-300"
                      />
                      <div className="absolute top-2.5 left-2.5 bg-[#B8901F] text-[#0A1E42] font-bold text-[9px] uppercase tracking-wider px-2 py-0.5 rounded shadow-xs">
                        {rel.kategori}
                      </div>
                    </div>

                    <div className="p-3.5 space-y-1.5">
                      <div className="text-[10px] text-slate-400 font-medium">
                        {formatDate(rel.tanggal)}
                      </div>
                      <h4 className="text-xs sm:text-sm font-bold text-[#0A1E42] group-hover:text-[#B8901F] transition-colors line-clamp-2 leading-snug">
                        {rel.judul}
                      </h4>
                    </div>
                  </div>

                  <div className="px-3.5 pb-3 pt-1 text-[11px] font-semibold text-[#0A1E42] group-hover:text-[#B8901F] flex items-center justify-between border-t border-slate-100">
                    <span>Baca Selengkapnya</span>
                    <span className="material-symbols-outlined text-[14px]">arrow_forward</span>
                  </div>
                </Link>
              ))}
            </div>
          </div>
        )}
      </div>
    </div>
  );
};

export default BeritaDetail;
