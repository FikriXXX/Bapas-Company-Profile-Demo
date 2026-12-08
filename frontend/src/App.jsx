import React, { Suspense, lazy } from "react";
import { BrowserRouter as Router, Routes, Route, Link } from "react-router-dom";
import Layout from "./components/Layout";

// Eager load primary landing page for zero CLS (Cumulative Layout Shift)
import Beranda from "./pages/Beranda";

// Code-split secondary routes
const Profil = lazy(() => import("./pages/Profil"));
const Layanan = lazy(() => import("./pages/Layanan"));
const DetailAlur = lazy(() => import("./pages/DetailAlur"));
const InformasiPublik = lazy(() => import("./pages/InformasiPublik"));
const Galeri = lazy(() => import("./pages/Galeri"));
const BeritaDetail = lazy(() => import("./pages/BeritaDetail"));
const Pengaduan = lazy(() => import("./pages/Pengaduan"));
const Kontak = lazy(() => import("./pages/Kontak"));

const PageFallback = () => (
  <div className="w-full min-h-[60vh] flex items-center justify-center bg-[#F8F6F1]">
    <div className="flex flex-col items-center gap-3">
      <div className="w-8 h-8 border-3 border-[#0A1E42] border-t-transparent rounded-full animate-spin"></div>
      <span className="text-xs font-semibold text-[#0A1E42] tracking-wider uppercase">Memuat Halaman...</span>
    </div>
  </div>
);

const NotFound = () => (
  <div className="w-full min-h-[60vh] flex items-center justify-center bg-[#F8F6F1] px-4 py-16">
    <div className="text-center space-y-3 max-w-md">
      <p className="text-5xl font-bold text-[#0A1E42]">404</p>
      <h1 className="text-lg font-semibold text-[#0A1E42]">Halaman tidak ditemukan</h1>
      <p className="text-sm text-slate-600">
        Halaman yang Anda cari tidak tersedia atau telah dipindahkan.
      </p>
      <Link
        to="/"
        className="inline-block mt-2 px-4 py-2 bg-[#0A1E42] hover:bg-[#061530] text-white rounded-lg text-sm font-semibold"
      >
        Kembali ke Beranda
      </Link>
    </div>
  </div>
);

function App() {
  return (
    <Router future={{ v7_startTransition: true, v7_relativeSplatPath: true }}>
      <Routes>
        <Route path="/" element={<Layout />}>
          <Route index element={<Beranda />} />
          <Route
            path="profil"
            element={
              <Suspense fallback={<PageFallback />}>
                <Profil />
              </Suspense>
            }
          />
          <Route
            path="layanan"
            element={
              <Suspense fallback={<PageFallback />}>
                <Layanan />
              </Suspense>
            }
          />
          <Route
            path="detail-alur"
            element={
              <Suspense fallback={<PageFallback />}>
                <DetailAlur />
              </Suspense>
            }
          />
          <Route
            path="informasi-publik"
            element={
              <Suspense fallback={<PageFallback />}>
                <InformasiPublik />
              </Suspense>
            }
          />
          <Route
            path="galeri"
            element={
              <Suspense fallback={<PageFallback />}>
                <Galeri />
              </Suspense>
            }
          />
          <Route
            path="berita"
            element={
              <Suspense fallback={<PageFallback />}>
                <Galeri />
              </Suspense>
            }
          />
          <Route
            path="berita/:slug"
            element={
              <Suspense fallback={<PageFallback />}>
                <BeritaDetail />
              </Suspense>
            }
          />
          <Route
            path="pengaduan"
            element={
              <Suspense fallback={<PageFallback />}>
                <Pengaduan />
              </Suspense>
            }
          />
          <Route
            path="kontak"
            element={
              <Suspense fallback={<PageFallback />}>
                <Kontak />
              </Suspense>
            }
          />
          <Route path="*" element={<NotFound />} />
        </Route>
      </Routes>
    </Router>
  );
}

export default App;