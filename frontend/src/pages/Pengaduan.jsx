import React, { useState, useEffect } from "react";
import Turnstile from "../components/Turnstile";

const Pengaduan = () => {
  const [formData, setFormData] = useState({
    name: "",
    identity: "",
    phone: "",
    category: "Petugas",
    description: "",
    is_anonymous: false,
    website_url: "", // Honeypot field (hidden from legitimate users)
  });

  const [formLoadedAt, setFormLoadedAt] = useState(0);
  const [loading, setLoading] = useState(false);
  const [submitted, setSubmitted] = useState(false);
  const [ticketNumber, setTicketNumber] = useState("");
  const [errorMsg, setErrorMsg] = useState("");
  const [captchaToken, setCaptchaToken] = useState("");
  const [captchaReset, setCaptchaReset] = useState(0);

  useEffect(() => {
    setFormLoadedAt(Date.now());
  }, []);

  const handleChange = (e) => {
    const { name, value, type, checked } = e.target;
    setFormData((prev) => ({
      ...prev,
      [name]: type === "checkbox" ? checked : value,
    }));
  };

  const handleSubmit = async (e) => {
    e.preventDefault();
    setLoading(true);
    setErrorMsg("");

    try {
      const payload = {
        ...formData,
        form_loaded_at: formLoadedAt,
        turnstile_token: captchaToken,
      };

      const res = await fetch("/api/pengaduan.php", {
        method: "POST",
        headers: {
          "Content-Type": "application/json",
        },
        body: JSON.stringify(payload),
      });

      const data = await res.json();
      if (res.ok && data.success) {
        setTicketNumber(data.ticket_number || "BAPAS-CONFIRMED");
        setSubmitted(true);
      } else {
        setErrorMsg(data.message || "Gagal mengirimkan pengaduan. Silakan coba kembali.");
        setCaptchaReset((n) => n + 1);
      }
    } catch (err) {
      setErrorMsg("Terjadi kendala koneksi ke server. Silakan periksa jaringan Anda.");
    } finally {
      setLoading(false);
    }
  };

  return (
    <div className="w-full bg-[#F8F6F1] font-sans text-[#22262E] min-h-screen pb-16 sm:pb-20">
      {/* Hero Section */}
      <section className="relative bg-[#0A1E42] text-white pt-14 sm:pt-20 pb-20 sm:pb-28 overflow-hidden border-b border-[#061530]">
        <div className="absolute inset-0 bg-batik-pattern opacity-[0.03] bg-[length:40px_40px]"></div>
        <div className="max-w-7xl mx-auto px-4 sm:px-6 md:px-12 lg:px-16 text-center relative z-10">
          <span className="text-[#E8C766] text-xs font-bold tracking-widest uppercase mb-2 block">
            INTEGRITAS &amp; AKUNTABILITAS
          </span>
          <h1 className="text-2xl sm:text-4xl md:text-5xl font-extrabold mb-3 sm:mb-4">
            Layanan Pengaduan Masyarakat
          </h1>
          <p className="text-xs sm:text-base md:text-lg max-w-2xl mx-auto text-white/80 leading-relaxed">
            Sampaikan laporan dugaan pelanggaran, ketidaksesuaian prosedur, atau
            pungutan liar secara aman. Identitas pelapor dilindungi penuh sesuai
            UU Perlindungan Data Pribadi (UU PDP).
          </p>
        </div>
      </section>

      {/* Main Content Area */}
      <section className="max-w-7xl mx-auto px-4 sm:px-6 md:px-12 lg:px-16 -mt-10 sm:-mt-14 relative z-20 mb-12 sm:mb-16">
        <div className="bg-white border border-[#E5E0D8] rounded-xl shadow-sm p-5 sm:p-8 md:p-12">
          <div className="grid grid-cols-1 lg:grid-cols-12 gap-8 lg:gap-12">
            {/* Left Column: Guarantees & External Whistleblowing Portals */}
            <div className="lg:col-span-5 space-y-6">
              <div>
                <h3 className="text-lg sm:text-2xl font-bold text-[#0A1E42] mb-2">
                  Komitmen Kerahasiaan
                </h3>
                <p className="text-xs sm:text-sm text-slate-600 leading-relaxed">
                  Bapas Kelas I Jakarta Timur/Utara menjamin kerahasiaan identitas
                  setiap pelapor (Whistleblower) serta tindak lanjut yang objektif
                  dan akuntabel.
                </p>
              </div>

              {/* National Channels */}
              <div className="space-y-4">
                <div className="p-4 rounded-lg bg-[#FAFBFC] border border-[#E5E0D8] flex items-start gap-3.5">
                  <div className="w-10 h-10 rounded-lg bg-[#0A1E42] text-white flex items-center justify-center shrink-0">
                    <span className="material-symbols-outlined text-[20px]">
                      policy
                    </span>
                  </div>
                  <div>
                    <h4 className="text-xs font-bold text-[#0A1E42] uppercase tracking-wider">
                      Kanal Pengaduan Nasional
                    </h4>
                    <p className="text-xs text-slate-700 mt-1 leading-relaxed">
                      Layanan penyampaian semua aspirasi dan pengaduan rakyat secara
                      terintegrasi melalui SP4N LAPOR!.
                    </p>
                    <a
                      href="https://www.lapor.go.id"
                      target="_blank"
                      rel="noopener noreferrer"
                      className="inline-flex items-center gap-1 text-[11px] font-bold text-[#0A1E42] hover:text-[#B8901F] mt-2 group"
                    >
                      Buka SP4N LAPOR!
                      <span className="material-symbols-outlined text-[14px] group-hover:translate-x-0.5 transition-transform">
                        arrow_forward
                      </span>
                    </a>
                  </div>
                </div>

                <div className="p-4 rounded-lg bg-[#FAFBFC] border border-[#E5E0D8] flex items-start gap-3.5">
                  <div className="w-10 h-10 rounded-lg bg-[#0A1E42] text-white flex items-center justify-center shrink-0">
                    <span className="material-symbols-outlined text-[20px]">
                      security
                    </span>
                  </div>
                  <div>
                    <h4 className="text-xs font-bold text-[#0A1E42] uppercase tracking-wider">
                      Whistleblowing Kemenimipas
                    </h4>
                    <p className="text-xs text-slate-700 mt-1 leading-relaxed">
                      Sistem pelaporan pelanggaran internal kementerian bagi aparatur
                      maupun masyarakat.
                    </p>
                    <a
                      href="https://wbs.kemenkumham.go.id"
                      target="_blank"
                      rel="noopener noreferrer"
                      className="inline-flex items-center gap-1 text-[11px] font-bold text-[#0A1E42] hover:text-[#B8901F] mt-2 group"
                    >
                      Buka Portal WBS
                      <span className="material-symbols-outlined text-[14px] group-hover:translate-x-0.5 transition-transform">
                        arrow_forward
                      </span>
                    </a>
                  </div>
                </div>
              </div>
            </div>

            {/* Right Column: Internal Complaint Submission Form */}
            <div className="lg:col-span-7 bg-[#FAFBFC] p-5 sm:p-8 rounded-xl border border-[#E5E0D8]">
              <h3 className="text-lg sm:text-xl font-bold text-[#0A1E42] mb-1">
                Formulir Pengaduan Internal
              </h3>
              <p className="text-xs text-slate-600 mb-6">
                Silakan isi data pengaduan Anda. Seluruh data identitas dienkripsi
                secara ketat pada basis data server kami.
              </p>

              {errorMsg && (
                <div className="mb-4 p-3 bg-rose-50 border border-rose-200 text-rose-700 text-xs rounded-lg flex items-center gap-2">
                  <span className="material-symbols-outlined text-base shrink-0">error</span>
                  <span>{errorMsg}</span>
                </div>
              )}

              {submitted ? (
                <div className="bg-[#DCFCE7] border border-[#BBF7D0] text-[#15803D] rounded-xl p-8 text-center space-y-3 shadow-xs">
                  <span className="material-symbols-outlined text-4xl">
                    check_circle
                  </span>
                  <h4 className="font-bold text-sm">Laporan Pengaduan Berhasil Diterima</h4>
                  <div className="py-2 px-4 bg-white/70 border border-[#BBF7D0] rounded-lg inline-block my-2">
                    <span className="text-[10px] uppercase tracking-wider text-slate-500 block">Nomor Tiket Pengaduan:</span>
                    <span className="font-mono text-base font-bold text-[#0A1E42]">{ticketNumber}</span>
                  </div>
                  <p className="text-xs leading-relaxed max-w-sm mx-auto text-emerald-800">
                    Aduan Anda telah disimpan secara aman dan terenkripsi. Tim verifikasi internal akan menindaklanjuti laporan dalam 3x24 jam hari kerja.
                  </p>
                </div>
              ) : (
                <form onSubmit={handleSubmit} className="space-y-4">
                  {/* Honeypot Spam Trap (Hidden visually & from screenreaders) */}
                  <div style={{ position: "absolute", left: "-9999px", opacity: 0, height: 0, overflow: "hidden" }} aria-hidden="true">
                    <label htmlFor="website_url">Website URL (leave blank)</label>
                    <input
                      type="text"
                      id="website_url"
                      name="website_url"
                      value={formData.website_url}
                      onChange={handleChange}
                      tabIndex={-1}
                      autoComplete="off"
                    />
                  </div>

                  {/* Anonymous Toggle Option */}
                  <div className="p-3.5 bg-[#FAFBFC] border border-[#E5E0D8] rounded-lg">
                    <label className="flex items-center gap-2.5 cursor-pointer select-none">
                      <input
                        type="checkbox"
                        name="is_anonymous"
                        checked={formData.is_anonymous}
                        onChange={handleChange}
                        className="w-4 h-4 rounded text-[#0A1E42] border-[#E5E0D8] focus:ring-[#0A1E42]"
                      />
                      <span className="text-xs font-semibold text-[#0A1E42]">
                        Kirim sebagai Laporan Anonim (Tanpa Mencantumkan Nama / NIK)
                      </span>
                    </label>
                  </div>

                  {!formData.is_anonymous && (
                    <>
                      <div className="space-y-1.5">
                        <label
                          htmlFor="name"
                          className="text-xs font-medium text-slate-700"
                        >
                          Nama Lengkap Pelapor <span className="text-rose-500">*</span>
                        </label>
                        <input
                          required={!formData.is_anonymous}
                          type="text"
                          id="name"
                          name="name"
                          value={formData.name}
                          onChange={handleChange}
                          className="w-full text-xs p-2.5 border border-[#E5E0D8] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#0A1E42] bg-white"
                          placeholder="Masukkan nama lengkap pelapor"
                        />
                      </div>

                      <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div className="space-y-1.5">
                          <label
                            htmlFor="identity"
                            className="text-xs font-medium text-slate-700"
                          >
                            Nomor Identitas (NIK/KTP) <span className="text-rose-500">*</span>
                          </label>
                          <input
                            required={!formData.is_anonymous}
                            type="text"
                            id="identity"
                            name="identity"
                            value={formData.identity}
                            onChange={handleChange}
                            className="w-full text-xs p-2.5 border border-[#E5E0D8] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#0A1E42] bg-white"
                            placeholder="16 Digit NIK KTP"
                          />
                        </div>

                        <div className="space-y-1.5">
                          <label
                            htmlFor="phone"
                            className="text-xs font-medium text-slate-700"
                          >
                            Nomor WhatsApp / Kontak <span className="text-rose-500">*</span>
                          </label>
                          <input
                            required={!formData.is_anonymous}
                            type="tel"
                            id="phone"
                            name="phone"
                            value={formData.phone}
                            onChange={handleChange}
                            className="w-full text-xs p-2.5 border border-[#E5E0D8] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#0A1E42] bg-white"
                            placeholder="Contoh: 08123456789"
                          />
                        </div>
                      </div>
                    </>
                  )}

                  <div className="space-y-1.5">
                    <label
                      htmlFor="category"
                      className="text-xs font-medium text-slate-700"
                    >
                      Kategori Pelanggaran <span className="text-rose-500">*</span>
                    </label>
                    <select
                      id="category"
                      name="category"
                      value={formData.category}
                      onChange={handleChange}
                      className="w-full text-xs p-2.5 border border-[#E5E0D8] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#0A1E42] bg-white"
                    >
                      <option value="Petugas">
                        Pelanggaran Kode Etik Petugas
                      </option>
                      <option value="Pungli">
                        Dugaan Pungutan Liar (Pungli)
                      </option>
                      <option value="Fasilitas">
                        Ketidaksesuaian Fasilitas Layanan
                      </option>
                      <option value="Prosedur">
                        Ketidakpatuhan Prosedur Hukum
                      </option>
                      <option value="Lainnya">
                        Lainnya
                      </option>
                    </select>
                  </div>

                  <div className="space-y-1.5">
                    <label
                      htmlFor="description"
                      className="text-xs font-medium text-slate-700"
                    >
                      Kronologi &amp; Detail Laporan <span className="text-rose-500">*</span>
                    </label>
                    <textarea
                      required
                      id="description"
                      name="description"
                      rows="4"
                      value={formData.description}
                      onChange={handleChange}
                      className="w-full text-xs p-2.5 border border-[#E5E0D8] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#0A1E42] bg-white leading-relaxed"
                      placeholder="Jelaskan detail kejadian, tanggal, dan nama oknum petugas terkait (jika ada)..."
                    />
                  </div>

                  <Turnstile action="pengaduan" onToken={setCaptchaToken} resetKey={captchaReset} />

                  <button
                    type="submit"
                    disabled={loading}
                    className="w-full bg-[#0A1E42] hover:bg-[#061530] text-white font-semibold py-3 px-6 rounded-lg transition-colors text-xs uppercase tracking-wider shadow-xs flex items-center justify-center gap-2"
                  >
                    {loading ? (
                      <>
                        <span className="material-symbols-outlined text-[16px] animate-spin">
                          progress_activity
                        </span>
                        <span>Mengirimkan Laporan...</span>
                      </>
                    ) : (
                      <>
                        <span className="material-symbols-outlined text-[16px]">
                          send
                        </span>
                        <span>Kirim Aduan Resmi</span>
                      </>
                    )}
                  </button>
                </form>
              )}
            </div>
          </div>
        </div>
      </section>
    </div>
  );
};

export default Pengaduan;