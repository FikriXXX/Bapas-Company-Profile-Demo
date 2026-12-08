import React, { useState, useEffect } from "react";
import { NavLink, Link } from "react-router-dom";

const Header = () => {
  const [isOpen, setIsOpen] = useState(false);
  const [settings, setSettings] = useState({
    alamat:
      "Jalan Pembina I No. 2, Kelurahan Cipinang Muara, Kecamatan Jatinegara, Kota Jakarta Timur, DKI Jakarta 13420",
    telepon: "(021) 4786-2244",
    email: "bapas.jaktimut@kemenkumham.go.id",
  });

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

    return () => controller.abort();
  }, []);

  const toggleMenu = () => {
    setIsOpen(!isOpen);
  };

  const navLinks = [
    { path: "/", label: "Beranda" },
    { path: "/profil", label: "Profil" },
    { path: "/layanan", label: "Layanan" },
    { path: "/informasi-publik", label: "Informasi Publik" },
    { path: "/berita", label: "Berita" },
    { path: "/pengaduan", label: "Pengaduan" },
    { path: "/kontak", label: "Kontak" },
  ];

  return (
    <>
      {/* Top Info Bar - Responsive wrap */}
      <div className="bg-[#0A1E42] text-white py-1.5 px-4 sm:px-6 md:px-12 lg:px-16 text-[11px] border-b border-white/10">
        <div className="max-w-7xl mx-auto flex flex-col sm:flex-row justify-between items-center gap-1.5 sm:gap-4">
          <div className="flex flex-wrap items-center justify-center sm:justify-start gap-x-4 gap-y-1 text-center sm:text-left text-white/90">
            <span className="inline-flex items-center gap-1">
              <span className="material-symbols-outlined text-[14px] text-[#E8C766]">
                location_on
              </span>
              <span className="truncate max-w-[280px] sm:max-w-none">
                {settings.alamat}
              </span>
            </span>
            <span className="inline-flex items-center gap-1">
              <span className="material-symbols-outlined text-[14px] text-[#E8C766]">
                call
              </span>
              <span>{settings.telepon}</span>
            </span>
            <span className="hidden md:inline-flex items-center gap-1">
              <span className="material-symbols-outlined text-[14px] text-[#E8C766]">
                mail
              </span>
              <span>{settings.email}</span>
            </span>
          </div>
        </div>
      </div>

      {/* Main Navbar: sticky harus menjadi anak langsung pembungkus halaman */}
      <header className="sticky top-0 z-50">
      <nav className="bg-white border-b border-[#E4E7EC] shadow-xs">
        <div className="max-w-7xl mx-auto px-4 sm:px-6 md:px-12 lg:px-16 h-16 md:h-20 flex justify-between items-center gap-2">
          <Link
            to="/"
            className="flex items-center gap-2.5 sm:gap-3 cursor-pointer min-w-0"
          >
            <img
              alt="Bapas Logo"
              width="44"
              height="44"
              decoding="async"
              className="h-9 sm:h-10 md:h-11 w-auto shrink-0 object-contain"
              src="/logo.webp"
              onError={(e) => { e.currentTarget.src = "/logo.png"; }}
            />
            <div className="min-w-0">
              <span className="text-sm sm:text-base md:text-xl font-bold text-[#0A1E42] tracking-tight block truncate">
                Bapas Jakarta Timur/Utara
              </span>
              <span className="text-[10px] text-slate-500 font-medium hidden sm:block">
                Kementerian Imigrasi dan Pemasyarakatan RI
              </span>
            </div>
          </Link>

          {/* Desktop Navigation Links */}
          <div className="hidden lg:flex items-center gap-5 xl:gap-7">
            {navLinks.map((link) => (
              <NavLink
                key={link.path}
                to={link.path}
                className={({ isActive }) =>
                  `text-xs xl:text-sm font-semibold tracking-wide transition-all duration-200 border-b-2 py-1 ${
                    isActive
                      ? "text-[#0A1E42] border-[#B8901F] font-bold"
                      : "text-slate-700 border-transparent hover:text-[#B8901F] hover:border-[#B8901F]/50"
                  }`
                }
              >
                {link.label}
              </NavLink>
            ))}
          </div>

          {/* Action / Mobile Toggle */}
          <div className="flex items-center gap-1 sm:gap-2 text-[#0A1E42]">
            <Link
              to="/kontak"
              className="hidden sm:inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-[#0A1E42] hover:bg-[#061530] text-white text-xs font-semibold shadow-xs transition-colors"
            >
              <span className="material-symbols-outlined text-[15px]">
                headset_mic
              </span>
              <span>Layanan Terpadu</span>
            </Link>

            {/* Mobile Hamburger Button */}
            <button
              onClick={toggleMenu}
              className="lg:hidden p-2 rounded-lg hover:bg-slate-100 text-slate-700 transition-colors"
              aria-label="Buka Menu"
            >
              <span className="material-symbols-outlined text-[24px]">
                {isOpen ? "close" : "menu"}
              </span>
            </button>
          </div>
        </div>

        {/* Mobile Navigation Drawer */}
        {isOpen && (
          <div className="lg:hidden bg-white border-t border-[#E4E7EC] py-3 px-4 shadow-lg animate-fade-in">
            <div className="flex flex-col gap-1">
              {navLinks.map((link) => (
                <NavLink
                  key={link.path}
                  to={link.path}
                  onClick={() => setIsOpen(false)}
                  className={({ isActive }) =>
                    `text-xs font-semibold tracking-wide py-2 px-3 rounded-lg transition-colors ${
                      isActive
                        ? "bg-[#0A1E42] text-white"
                        : "text-slate-700 hover:bg-slate-50"
                    }`
                  }
                >
                  {link.label}
                </NavLink>
              ))}
            </div>
          </div>
        )}
      </nav>
      </header>
    </>
  );
};

export default Header;
