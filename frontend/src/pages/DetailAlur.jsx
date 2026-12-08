import React from "react";
import { Link } from "react-router-dom";

const DetailAlur = () => {
  const steps = [
    {
      num: 1,
      title: "Penerimaan Permintaan",
      icon: "inbox",
      desc: "Bapas menerima surat permintaan resmi pembuatan Litmas dari instansi peminta (Kepolisian, Kejaksaan, Pengadilan, Rutan, atau Lapas). Surat diregistrasi ke dalam sistem administrasi persuratan Bapas.",
    },
    {
      num: 2,
      title: "Penunjukan Pembimbing Kemasyarakatan",
      icon: "assignment_ind",
      desc: "Kepala Bapas mendisposisikan surat kepada Kepala Sub Seksi terkait, yang kemudian menunjuk Pembimbing Kemasyarakatan (PK) untuk menangani kasus tersebut dan melakukan penelitian lapangan.",
    },
    {
      num: 3,
      title: "Pengumpulan Data & Wawancara",
      icon: "record_voice_over",
      desc: "PK melakukan observasi, wawancara mendalam, dan pengumpulan data secara langsung terhadap Klien, keluarga Klien (penjamin), korban, aparat desa, serta tokoh masyarakat sekitar.",
    },
    {
      num: 4,
      title: "Sidang Tim Pengamat Pemasyarakatan",
      icon: "gavel",
      desc: "Draf laporan Litmas yang disusun PK dipresentasikan dan dibahas secara kolektif dalam Sidang Tim Pengamat Pemasyarakatan (TPP) internal Bapas untuk menilai objektivitas dan ketepatan rekomendasinya.",
    },
    {
      num: 5,
      title: "Penyerahan Hasil Litmas",
      icon: "send",
      isFinal: true,
      desc: "Laporan Litmas final yang telah disetujui dan ditandatangani oleh Kepala Bapas diserahkan secara resmi kepada instansi peminta untuk digunakan sebagai bahan pertimbangan keputusan hukum.",
    },
  ];

  const requirements = [
    "Surat Permintaan Resmi dari Instansi Terkait (Polisi/Jaksa/Hakim/Lapas)",
    "Fotokopi Kartu Tanda Penduduk (KTP) Klien & Penjamin",
    "Fotokopi Kartu Keluarga (KK) Klien & Penjamin",
    "Surat Keterangan Domisili dari Kelurahan (Jika alamat tinggal berbeda dengan KTP)",
    "Pasfoto Berwarna terbaru klien (ukuran 4x6)",
  ];

  return (
    <div className="w-full bg-neutral-light min-h-screen">
      <section className="bg-primary text-white py-16 px-4 md:px-16 relative overflow-hidden">
        <div className="absolute inset-0 opacity-[0.03] bg-batik-pattern bg-[length:40px_40px]"></div>

        <div className="max-w-7xl mx-auto grid grid-cols-1 lg:grid-cols-2 gap-12 items-center relative z-10">
          <div className="space-y-6">
            <div className="inline-flex items-center gap-2 px-3 py-1.5 rounded-full bg-white/10 border border-white/20 text-xs font-semibold text-secondary-fixed">
              <span className="material-symbols-outlined text-[16px]">
                menu_book
              </span>
              Informasi Layanan Utama
            </div>
            <h1 className="text-3xl md:text-5xl font-extrabold leading-tight">
              Detail Alur Layanan Litmas
            </h1>
            <p className="text-sm md:text-base text-white/80 leading-relaxed max-w-xl">
              Penelitian Kemasyarakatan (Litmas) adalah laporan hasil penelitian
              komprehensif mengenai latar belakang kehidupan Klien
              Pemasyarakatan untuk memberikan rekomendasi objektif bagi proses
              hukum dan reintegrasi sosial.
            </p>
          </div>

          {/* Right Hero Side: Clean SVG illustration */}
          <div className="hidden lg:flex justify-center">
            <div className="w-full max-w-sm aspect-[4/3] bg-white/5 rounded-xl border border-white/10 flex flex-col items-center justify-center p-8 text-center backdrop-blur-sm">
              <span className="material-symbols-outlined text-[72px] text-secondary-fixed mb-4">
                flowsheet
              </span>
              <h4 className="font-bold text-white mb-2">
                Alur Transparan & Terukur
              </h4>
              <p className="text-xs text-white/60 leading-relaxed">
                Setiap laporan Penelitian Kemasyarakatan (Litmas) dikerjakan
                secara sistematis, profesional, dan bebas dari pungutan liar.
              </p>
            </div>
          </div>
        </div>
      </section>

      {/* Main Flow & Requirements Layout */}
      <section className="py-16 px-4 md:px-16 max-w-7xl mx-auto grid grid-cols-1 lg:grid-cols-12 gap-12">
        <div className="lg:col-span-8 space-y-12">
          <div className="space-y-3">
            <h2 className="text-2xl md:text-3xl font-extrabold text-primary">
              Proses &amp; Tahapan Pelaksanaan
            </h2>
            <p className="text-sm md:text-base text-neutral-dark/70">
              Berikut adalah langkah-langkah standar dalam proses penyusunan
              laporan Penelitian Kemasyarakatan (Litmas) di Bapas Jakarta
              Timur/Utara.
            </p>
          </div>

          <div className="relative border-l-2 border-border-subtle ml-6 space-y-10">
            {steps.map((step) => (
              <div key={step.num} className="relative pl-10 group">
                <div
                  className={`absolute -left-[21px] top-1 w-10 h-10 rounded-full bg-white border-2 flex items-center justify-center font-bold shadow-sm transition-all duration-300 ${
                    step.isFinal
                      ? "border-secondary bg-secondary-fixed text-primary"
                      : "border-primary text-primary group-hover:bg-primary group-hover:text-white"
                  }`}
                >
                  {step.isFinal ? (
                    <span className="material-symbols-outlined text-[18px]">
                      check
                    </span>
                  ) : (
                    step.num
                  )}
                </div>

                {/* Timeline Card */}
                <div
                  className={`bg-white p-6 md:p-8 rounded-xl border shadow-[0_4px_12px_rgba(10,30,66,0.03)] hover:shadow-md transition-shadow ${
                    step.isFinal
                      ? "border-secondary-fixed/50"
                      : "border-border-subtle"
                  }`}
                >
                  <h3 className="text-lg md:text-xl font-bold text-primary mb-3 flex items-center gap-2">
                    <span className="material-symbols-outlined text-secondary font-bold">
                      {step.icon}
                    </span>
                    {step.title}
                  </h3>
                  <p className="text-sm md:text-base text-neutral-dark/80 leading-relaxed text-justify">
                    {step.desc}
                  </p>
                </div>
              </div>
            ))}
          </div>
        </div>

        <div className="lg:col-span-4 space-y-6">
          <div className="sticky top-24 space-y-6">
            <div className="bg-white rounded-xl border border-border-subtle overflow-hidden shadow-sm">
              <div className="bg-primary px-6 py-4">
                <h3 className="text-md font-bold text-white flex items-center gap-2 uppercase tracking-wider">
                  <span className="material-symbols-outlined text-secondary-fixed">
                    folder_open
                  </span>
                  Persyaratan Dokumen
                </h3>
              </div>
              <div className="p-6 space-y-4">
                <p className="text-xs text-neutral-dark/60 leading-relaxed">
                  Dokumen umum yang perlu disiapkan oleh pihak keluarga/penjamin
                  saat wawancara Litmas:
                </p>
                <ul className="space-y-3.5">
                  {requirements.map((req, idx) => (
                    <li key={idx} className="flex items-start gap-2.5">
                      <span className="material-symbols-outlined text-secondary shrink-0 text-[18px]">
                        task_alt
                      </span>
                      <span className="text-xs md:text-sm text-neutral-dark/85 leading-tight">
                        {req}
                      </span>
                    </li>
                  ))}
                </ul>
                <div className="mt-6 p-4 bg-primary/5 rounded-lg border-l-4 border-primary">
                  <p className="text-xs text-neutral-dark/80 flex items-start gap-2">
                    <span className="material-symbols-outlined text-primary text-[18px] shrink-0">
                      info
                    </span>
                    <span>
                      Catatan: Persyaratan khusus dapat berbeda tergantung jenis
                      kasus (Anak Berhadapan dengan Hukum, Integrasi
                      PB/CB/Asimilasi).
                    </span>
                  </p>
                </div>
              </div>
            </div>

            {/* Assistance Card */}
            <div className="bg-white rounded-xl border border-border-subtle p-6 shadow-sm text-center">
              <div className="w-12 h-12 bg-primary/10 rounded-full flex items-center justify-center mx-auto mb-4 text-primary">
                <span className="material-symbols-outlined">help_center</span>
              </div>
              <h4 className="text-md font-bold text-primary mb-2">
                Butuh Bantuan?
              </h4>
              <p className="text-xs text-neutral-dark/70 mb-6 leading-relaxed">
                Jika Anda mengalami kesulitan atau memiliki pertanyaan terkait
                persyaratan layanan Litmas.
              </p>
              <Link
                to="/kontak"
                className="inline-flex items-center justify-center w-full px-6 py-3 bg-primary text-white font-bold rounded-lg hover:bg-primary-dark transition-colors text-xs uppercase tracking-wider"
              >
                Hubungi Kami
              </Link>
            </div>
          </div>
        </div>
      </section>
    </div>
  );
};

export default DetailAlur;
