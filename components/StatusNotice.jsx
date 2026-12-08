import React from "react";

// Keterangan memuat / kosong / gagal. Dipakai agar situs tidak pernah
// menampilkan data contoh seolah-olah data resmi.
const ICONS = {
  loading: "progress_activity",
  empty: "inbox",
  error: "cloud_off",
};

const StatusNotice = ({ type = "empty", message, onRetry }) => (
  <div
    role={type === "error" ? "alert" : "status"}
    className="w-full bg-white border border-[#E5E0D8] rounded-xl p-10 text-center text-slate-500"
  >
    <span
      className={`material-symbols-outlined text-4xl text-slate-300 mb-2 ${
        type === "loading" ? "animate-spin" : ""
      }`}
    >
      {ICONS[type]}
    </span>
    <p className="text-sm font-semibold">{message}</p>
    {onRetry && (
      <button
        type="button"
        onClick={onRetry}
        className="mt-4 px-4 py-2 rounded-lg bg-[#0A1E42] hover:bg-[#061530] text-white text-xs font-semibold"
      >
        Coba Lagi
      </button>
    )}
  </div>
);

export default StatusNotice;
