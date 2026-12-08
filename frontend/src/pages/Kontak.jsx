import React, { useState, useEffect } from "react";
import { safeMapsEmbedUrl } from "../utils/safeUrl";
import Turnstile from "../components/Turnstile";

const Kontak = () => {
  const [settings, setSettings] = useState({
    alamat: "Jalan Pembina I No. 2, Kelurahan Cipinang Muara, Kecamatan Jatinegara, Kota Jakarta Timur, DKI Jakarta 13420",
    telepon: "(021) 4786-2244",
    email: "bapas.jaktimut@kemenkumham.go.id",
    jam_layanan: "Senin – Jumat, 08.00 – 16.00 WIB",
    google_maps_embed_url: "https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d3966.3093202951954!2d106.88248417578054!3d-6.227934793760195!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x2e69f368fcbd37e7%3A0x71367ba0fac0556d!2sCorrectional%20Centers%20Class%20I%20North-East%20Jakarta!5e0!3m2!1sid!2sid!4v1725956000000!5m2!1sid!2sid",
  });

  const [formData, setFormData] = useState({
    name: "",
    email: "",
    phone: "",
    subject: "Pengaduan",
    message: "",
  });

  const [submitted, setSubmitted] = useState(false);
  const [loading, setLoading] = useState(false);
  const [errorMsg, setErrorMsg] = useState("");
  const [captchaToken, setCaptchaToken] = useState("");
  const [captchaReset, setCaptchaReset] = useState(0);

  useEffect(() => {
    const controller = new AbortController();
    fetch("/api/settings.php", { signal: controller.signal })
      .then((res) => res.json())
      .then((res) => {
        if (res && res.success && res.data) {
          setSettings((prev) => ({ ...prev, ...res.data }));
        }
      })
      .catch((err) => {
        if (err.name !== "AbortError") {
          console.warn("Gagal memuat pengaturan kontak:", err);
        }
      });

    return () => controller.abort();
  }, []);

  const handleChange = (e) => {
    setFormData({
      ...formData,
      [e.target.name]: e.target.value,
    });
  };

  const handleSubmit = async (e) => {
    e.preventDefault();
    setLoading(true);
    setErrorMsg("");

    try {
      const res = await fetch("/api/kontak_submit.php", {
        method: "POST",
        headers: {
          "Content-Type": "application/json",
        },
        body: JSON.stringify({ ...formData, turnstile_token: captchaToken }),
      });

      const data = await res.json();
      if (res.ok && data.success) {
        setSubmitted(true);
      } else {
        setErrorMsg(data.message || "Gagal mengirimkan pesan. Silakan coba kembali.");
        setCaptchaReset((n) => n + 1);
      }
    } catch (err) {
      setErrorMsg("Kendala koneksi ke server. Pastikan Anda terhubung ke jaringan internet.");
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
            PUSAT INFORMASI &amp; KONSULTASI
          </span>
          <h1 className="text-2xl sm:text-4xl md:text-5xl font-extrabold mb-3 sm:mb-4">
            Hubungi Kami
          </h1>
          <p className="text-xs sm:text-base md:text-lg max-w-2xl mx-auto text-white/80 leading-relaxed">
            Silakan hubungi tim layanan kami atau kunjungi kantor Balai
            Pemasyarakatan Kelas I Jakarta Timur/Utara untuk mendapatkan
            informasi dan konsultasi terpadu.
          </p>
        </div>
      </section>

      {/* Main Content Area */}
      <section className="max-w-7xl mx-auto px-4 sm:px-6 md:px-12 lg:px-16 -mt-10 sm:-mt-14 relative z-20 mb-12 sm:mb-16">
        <div className="bg-white border border-[#E5E0D8] rounded-xl shadow-sm p-5 sm:p-8 md:p-12">
          <div className="grid grid-cols-1 lg:grid-cols-12 gap-8 lg:gap-12">
            {/* Left Column: Contact Detail Cards */}
            <div className="lg:col-span-5 space-y-6">
              <div>
                <h3 className="text-lg sm:text-2xl font-bold text-[#0A1E42] mb-2">
                  Informasi Kontak Resmi
                </h3>
                <p className="text-xs sm:text-sm text-slate-600 leading-relaxed">
                  Kami siap melayani kebutuhan informasi pembimbingan, litmas,
                  dan pelaporan kemasyarakatan.
                </p>
              </div>

              <div className="space-y-4">
                {/* Address Card */}
                <div className="p-4 rounded-lg bg-[#FAFBFC] border border-[#E5E0D8] flex items-start gap-3.5">
                  <div className="w-10 h-10 rounded-lg bg-[#0A1E42] text-white flex items-center justify-center shrink-0">
                    <span className="material-symbols-outlined text-[20px]">
                      location_on
                    </span>
                  </div>
                  <div>
                    <h4 className="text-xs font-bold text-[#0A1E42] uppercase tracking-wider">
                      Alamat Kantor
                    </h4>
                    <p className="text-xs text-slate-700 mt-1 leading-relaxed">
                      {settings.alamat}
                    </p>
                  </div>
                </div>

                {/* Phone Card */}
                <div className="p-4 rounded-lg bg-[#FAFBFC] border border-[#E5E0D8] flex items-start gap-3.5">
                  <div className="w-10 h-10 rounded-lg bg-[#0A1E42] text-white flex items-center justify-center shrink-0">
                    <span className="material-symbols-outlined text-[20px]">
                      call
                    </span>
                  </div>
                  <div>
                    <h4 className="text-xs font-bold text-[#0A1E42] uppercase tracking-wider">
                      Telepon / WhatsApp
                    </h4>
                    <p className="text-xs text-slate-700 mt-1">
                      {settings.telepon}
                    </p>
                  </div>
                </div>

                {/* Email Card */}
                <div className="p-4 rounded-lg bg-[#FAFBFC] border border-[#E5E0D8] flex items-start gap-3.5">
                  <div className="w-10 h-10 rounded-lg bg-[#0A1E42] text-white flex items-center justify-center shrink-0">
                    <span className="material-symbols-outlined text-[20px]">
                      mail
                    </span>
                  </div>
                  <div>
                    <h4 className="text-xs font-bold text-[#0A1E42] uppercase tracking-wider">
                      Email Kedinasan
                    </h4>
                    <p className="text-xs text-slate-700 mt-1 break-all">
                      {settings.email}
                    </p>
                  </div>
                </div>

                {/* Office Hours Card */}
                <div className="p-4 rounded-lg bg-[#FAFBFC] border border-[#E5E0D8] flex items-start gap-3.5">
                  <div className="w-10 h-10 rounded-lg bg-[#0A1E42] text-white flex items-center justify-center shrink-0">
                    <span className="material-symbols-outlined text-[20px]">
                      schedule
                    </span>
                  </div>
                  <div>
                    <h4 className="text-xs font-bold text-[#0A1E42] uppercase tracking-wider">
                      Jam Layanan Tatap Muka
                    </h4>
                    <p className="text-xs text-slate-700 mt-1">
                      {settings.jam_layanan}
                    </p>
                  </div>
                </div>
              </div>
            </div>

            {/* Right Column: Contact & Message Form */}
            <div className="lg:col-span-7 bg-[#FAFBFC] p-5 sm:p-8 rounded-xl border border-[#E5E0D8]">
              <h3 className="text-lg sm:text-xl font-bold text-[#0A1E42] mb-1">
                Kirimkan Pesan atau Pertanyaan
              </h3>
              <p className="text-xs text-slate-600 mb-6">
                Isi formulir di bawah ini untuk terhubung langsung dengan petugas kami.
              </p>

              {errorMsg && (
                <div className="mb-4 p-3 bg-rose-50 border border-rose-200 text-rose-700 text-xs rounded-lg flex items-center gap-2">
                  <span className="material-symbols-outlined text-sm shrink-0">error</span>
                  <span>{errorMsg}</span>
                </div>
              )}

              {submitted ? (
                <div className="bg-[#DCFCE7] border border-[#BBF7D0] text-[#15803D] rounded-xl p-8 text-center space-y-3 shadow-xs">
                  <span className="material-symbols-outlined text-4xl">
                    check_circle
                  </span>
                  <h4 className="font-bold text-sm">Pesan Berhasil Terkirim!</h4>
                  <p className="text-xs leading-relaxed max-w-sm mx-auto text-emerald-800">
                    Terima kasih telah menghubungi kami. Tim kami akan menindaklanjuti
                    pesan Anda dalam waktu 1x24 jam hari kerja.
                  </p>
                </div>
              ) : (
                <form onSubmit={handleSubmit} className="space-y-4">
                  <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    {/* Name */}
                    <div>
                      <label
                        htmlFor="name"
                        className="block text-xs font-medium text-slate-700 mb-1.5"
                      >
                        Nama Lengkap <span className="text-rose-500">*</span>
                      </label>
                      <input
                        required
                        type="text"
                        id="name"
                        name="name"
                        value={formData.name}
                        onChange={handleChange}
                        className="w-full text-xs p-2.5 border border-[#E5E0D8] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#0A1E42] bg-white"
                        placeholder="Contoh: Budi Santoso"
                      />
                    </div>

                    {/* Phone */}
                    <div>
                      <label
                        htmlFor="phone"
                        className="block text-xs font-medium text-slate-700 mb-1.5"
                      >
                        Nomor WhatsApp <span className="text-rose-500">*</span>
                      </label>
                      <input
                        required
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

                  {/* Email */}
                  <div>
                    <label
                      htmlFor="email"
                      className="block text-xs font-medium text-slate-700 mb-1.5"
                    >
                      Alamat Email <span className="text-rose-500">*</span>
                    </label>
                    <input
                      required
                      type="email"
                      id="email"
                      name="email"
                      value={formData.email}
                      onChange={handleChange}
                      className="w-full text-xs p-2.5 border border-[#E5E0D8] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#0A1E42] bg-white"
                      placeholder="Contoh: budi@gmail.com"
                    />
                  </div>

                  {/* Subject Category */}
                  <div>
                    <label
                      htmlFor="subject"
                      className="block text-xs font-medium text-slate-700 mb-1.5"
                    >
                      Kategori Kepentingan
                    </label>
                    <select
                      id="subject"
                      name="subject"
                      value={formData.subject}
                      onChange={handleChange}
                      className="w-full text-xs p-2.5 border border-[#E5E0D8] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#0A1E42] bg-white"
                    >
                      <option value="Pengaduan">Pengaduan Kualitas Layanan</option>
                      <option value="Litmas">Pertanyaan Terkait Berkas Litmas</option>
                      <option value="Bimbingan">Informasi Jadwal Wajib Lapor / Bimbingan</option>
                      <option value="Kerjasama">Kemitraan Pokmas Lipas</option>
                    </select>
                  </div>

                  {/* Message */}
                  <div>
                    <label
                      htmlFor="message"
                      className="block text-xs font-medium text-slate-700 mb-1.5"
                    >
                      Isi Pesan / Pertanyaan <span className="text-rose-500">*</span>
                    </label>
                    <textarea
                      required
                      id="message"
                      name="message"
                      rows="4"
                      value={formData.message}
                      onChange={handleChange}
                      className="w-full text-xs p-2.5 border border-[#E5E0D8] rounded-lg focus:outline-none focus:ring-2 focus:ring-[#0A1E42] bg-white leading-relaxed"
                      placeholder="Tuliskan pesan atau pertanyaan Anda secara lengkap..."
                    />
                  </div>

                  <Turnstile action="kontak" onToken={setCaptchaToken} resetKey={captchaReset} />

                  <button
                    type="submit"
                    disabled={loading}
                    className="w-full bg-[#0A1E42] hover:bg-[#061530] disabled:opacity-50 text-white font-semibold py-3 px-6 rounded-lg transition-colors text-xs uppercase tracking-wider shadow-xs flex items-center justify-center gap-2"
                  >
                    {loading ? (
                      <>
                        <div className="w-4 h-4 border-2 border-white border-t-transparent rounded-full animate-spin"></div>
                        <span>Mengirim Pesan...</span>
                      </>
                    ) : (
                      <span>Kirim Pesan Sekarang</span>
                    )}
                  </button>
                </form>
              )}
            </div>
          </div>
        </div>
      </section>

      {/* Map Section */}
      <section className="max-w-7xl mx-auto px-4 sm:px-6 md:px-12 lg:px-16">
        <div className="bg-white border border-[#E5E0D8] rounded-xl overflow-hidden p-4 sm:p-6 shadow-xs">
          <div className="text-center py-2 mb-4">
            <h3 className="text-sm sm:text-base font-bold text-[#0A1E42] uppercase tracking-wider">
              Lokasi Kantor Fisik
            </h3>
            <p className="text-xs text-slate-500 mt-0.5">
              Balai Pemasyarakatan Kelas I Jakarta Timur/Utara
            </p>
          </div>

          {safeMapsEmbedUrl(settings.google_maps_embed_url) ? (
            <div className="space-y-4">
              <div className="w-full aspect-[16/9] sm:h-96 rounded-lg overflow-hidden border border-[#E5E0D8] shadow-inner">
                <iframe
                  title="Peta Lokasi Bapas"
                  src={safeMapsEmbedUrl(settings.google_maps_embed_url)}
                  width="100%"
                  height="100%"
                  style={{ border: 0 }}
                  allowFullScreen=""
                  loading="lazy"
                  referrerPolicy="no-referrer-when-downgrade"
                ></iframe>
              </div>
              <div className="flex flex-col sm:flex-row items-center justify-between gap-3 pt-2">
                <div className="flex items-center gap-2 text-xs text-slate-600">
                  <span className="material-symbols-outlined text-base text-[#B8901F]">location_on</span>
                  <span className="font-medium">{settings.alamat}</span>
                </div>
                <a
                  href="https://maps.app.goo.gl/U4izbHDqxZBwhWaQ6"
                  target="_blank"
                  rel="noopener noreferrer"
                  className="inline-flex items-center gap-1.5 px-4 py-2 bg-[#0A1E42] hover:bg-[#061530] text-white rounded-lg text-xs font-semibold shadow-xs transition-colors shrink-0"
                >
                  <span className="material-symbols-outlined text-sm">directions</span>
                  <span>Petunjuk Arah (Google Maps)</span>
                  <span className="material-symbols-outlined text-xs">open_in_new</span>
                </a>
              </div>
            </div>
          ) : (
            <div className="w-full h-72 sm:h-80 bg-[#FAFBFC] rounded-lg overflow-hidden flex flex-col items-center justify-center p-6 text-center border border-dashed border-[#E5E0D8]">
              <span className="material-symbols-outlined text-4xl text-rose-500 mb-2">
                location_on
              </span>
              <h4 className="text-xs sm:text-sm font-bold text-[#0A1E42]">
                {settings.alamat}
              </h4>
              <a
                href={`https://maps.google.com/?q=${encodeURIComponent(settings.alamat)}`}
                target="_blank"
                rel="noopener noreferrer"
                className="mt-4 inline-flex items-center gap-1.5 bg-[#B8901F] text-[#0A1E42] px-4 py-2 rounded-lg text-xs font-bold hover:bg-[#E8C766] transition-colors"
              >
                <span className="material-symbols-outlined text-sm">map</span>
                <span>Buka di Google Maps</span>
              </a>
            </div>
          )}
        </div>
      </section>
    </div>
  );
};

export default Kontak;
