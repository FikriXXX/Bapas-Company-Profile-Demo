import React, { useState, useEffect } from "react";
import { Link } from "react-router-dom";
import { safeHttpUrl } from "../utils/safeUrl";

const Footer = () => {
  const [settings, setSettings] = useState({
    alamat:
      "Jalan Pembina I No. 2, Kelurahan Cipinang Muara, Kecamatan Jatinegara, Jakarta Timur",
    telepon: "(021) 4786-2244",
    email: "bapas.jaktimut@kemenkumham.go.id",
    jam_layanan: "Senin - Jumat, 08.00 - 16.00 WIB",
    link_instagram: "https://instagram.com/bapas_jaktimut",
    link_facebook: "https://facebook.com/bapasjaktimut",
  });
  const [footerDesc, setFooterDesc] = useState(
    "Unit Pelaksana Teknis Pemasyarakatan di bawah Kementerian Imigrasi dan Pemasyarakatan Republik Indonesia (Kemenimipas) yang bertugas melaksanakan pembimbingan kemasyarakatan yang profesional, akuntabel, sinergi, transparan, dan inovatif.",
  );

  useEffect(() => {
    const controller = new AbortController();

    fetch("/api/settings.php", { signal: controller.signal })
      .then((res) => res.json())
      .then((res) => {
        if (res && res.success && res.data) {
          setSettings((prev) => ({ ...prev, ...res.data }));
        }
      })
      .catch(() => {});

    fetch("/api/konten.php", { signal: controller.signal })
      .then((res) => res.json())
      .then((res) => {
        if (res && res.success && res.data && res.data.footer_deskripsi) {
          setFooterDesc(res.data.footer_deskripsi);
        }
      })
      .catch(() => {});

    return () => controller.abort();
  }, []);

  return (
    <footer className="bg-primary text-white bg-[#0A1E42]" id="footer">
      <div className="max-w-7xl mx-auto px-4 md:px-16 pt-16 pb-8">
        <div className="grid grid-cols-1 lg:grid-cols-12 gap-12 pb-12 border-b border-white/10">
          {/* Brand and Description */}
          <div className="lg:col-span-5 space-y-6">
            <div className="flex items-center gap-3">
              <img
                alt="Bapas Logo"
                width="48"
                height="48"
                loading="lazy"
                decoding="async"
                className="h-12 w-auto shrink-0 object-contain"
                src="/logo.webp"
                onError={(e) => { e.currentTarget.src = "/logo.png"; }}
              />
              <span className="text-xl font-bold tracking-tight text-white">
                Bapas Jakarta Timur/Utara
              </span>
            </div>
            <p className="text-sm text-white/80 leading-relaxed max-w-md">
              {footerDesc}
            </p>
            <div className="flex gap-4">
              {safeHttpUrl(settings.link_instagram) && (
                <a
                  className="w-10 h-10 rounded-full bg-white/10 flex items-center justify-center hover:bg-secondary hover:text-primary transition-colors cursor-pointer"
                  href={safeHttpUrl(settings.link_instagram)}
                  target="_blank"
                  rel="noopener noreferrer"
                  aria-label="Instagram"
                >
                  <span className="material-symbols-outlined text-[20px]">
                    share
                  </span>
                </a>
              )}
              {safeHttpUrl(settings.link_facebook) && (
                <a
                  className="w-10 h-10 rounded-full bg-white/10 flex items-center justify-center hover:bg-secondary hover:text-primary transition-colors cursor-pointer"
                  href={safeHttpUrl(settings.link_facebook)}
                  target="_blank"
                  rel="noopener noreferrer"
                  aria-label="Facebook"
                >
                  <span className="material-symbols-outlined text-[20px]">
                    public
                  </span>
                </a>
              )}
              <a
                className="w-10 h-10 rounded-full bg-white/10 flex items-center justify-center hover:bg-secondary hover:text-primary transition-colors cursor-pointer"
                href={`mailto:${settings.email}`}
                aria-label="Email"
              >
                <span className="material-symbols-outlined text-[20px]">
                  mail
                </span>
              </a>
            </div>
          </div>

          {/* Contact Details */}
          <div className="lg:col-span-3 space-y-4">
            <h4 className="text-md font-bold uppercase tracking-wider text-secondary-fixed border-b border-white/10 pb-2">
              Hubungi Kami
            </h4>
            <ul className="space-y-3 text-sm text-white/85">
              <li className="flex items-start gap-2">
                <span className="material-symbols-outlined text-secondary text-[18px] shrink-0 mt-0.5">
                  location_on
                </span>
                <span>{settings.alamat}</span>
              </li>
              <li className="flex items-center gap-2">
                <span className="material-symbols-outlined text-secondary text-[18px] shrink-0">
                  call
                </span>
                <span>{settings.telepon}</span>
              </li>
              <li className="flex items-center gap-2">
                <span className="material-symbols-outlined text-secondary text-[18px] shrink-0">
                  mail
                </span>
                <span className="break-all">{settings.email}</span>
              </li>
              <li className="flex items-center gap-2">
                <span className="material-symbols-outlined text-secondary text-[18px] shrink-0">
                  schedule
                </span>
                <span>{settings.jam_layanan}</span>
              </li>
            </ul>
          </div>

          {/* Akses Layanan & Informasi Online */}
          <div className="lg:col-span-4 space-y-4">
            <h4 className="text-md font-bold uppercase tracking-wider text-secondary-fixed border-b border-white/10 pb-2">
              Akses &amp; Informasi Publik
            </h4>
            <div className="grid grid-cols-2 gap-x-4 gap-y-2.5">
              <Link
                to="/layanan"
                className="text-white/85 text-xs hover:text-secondary-fixed flex items-center gap-1"
              >
                <span className="material-symbols-outlined text-[14px]">
                  chevron_right
                </span>{" "}
                Daftar Layanan
              </Link>
              <Link
                to="/pengaduan"
                className="text-white/85 text-xs hover:text-secondary-fixed flex items-center gap-1"
              >
                <span className="material-symbols-outlined text-[14px]">
                  chevron_right
                </span>{" "}
                Pengaduan Online
              </Link>
              <Link
                to="/berita"
                className="text-white/85 text-xs hover:text-secondary-fixed flex items-center gap-1"
              >
                <span className="material-symbols-outlined text-[14px]">
                  chevron_right
                </span>{" "}
                Berita &amp; Kegiatan
              </Link>
              <Link
                to="/informasi-publik"
                className="text-white/85 text-xs hover:text-secondary-fixed flex items-center gap-1"
              >
                <span className="material-symbols-outlined text-[14px]">
                  chevron_right
                </span>{" "}
                Informasi Publik
              </Link>
              <Link
                to="/profil"
                className="text-white/85 text-xs hover:text-secondary-fixed flex items-center gap-1"
              >
                <span className="material-symbols-outlined text-[14px]">
                  chevron_right
                </span>{" "}
                Profil Institusi
              </Link>
              <Link
                to="/kontak"
                className="text-white/85 text-xs hover:text-secondary-fixed flex items-center gap-1"
              >
                <span className="material-symbols-outlined text-[14px]">
                  chevron_right
                </span>{" "}
                Kontak &amp; Lokasi
              </Link>
            </div>
          </div>
        </div>

        {/* Copyright */}
        <div className="pt-8 text-center">
          <span className="text-xs text-white/60">
            &copy; {new Date().getFullYear()} Balai Pemasyarakatan Kelas I
            Jakarta Timur/Utara. Hak Cipta Dilindungi.
          </span>
        </div>
      </div>
    </footer>
  );
};

export default Footer;
