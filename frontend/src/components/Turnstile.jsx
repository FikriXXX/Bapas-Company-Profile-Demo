import React, { useEffect, useRef, useState } from "react";

// Cloudflare Turnstile opsional. Aktif hanya bila server melapor enabled (lihat
// /api/captcha.php); bila tidak, komponen tidak menampilkan apa pun.
// resetKey: naikkan nilainya (mis. setelah kiriman gagal) agar token baru diminta.
let configPromise = null;
const loadConfig = () => {
  configPromise ??= fetch("/api/captcha.php")
    .then((r) => r.json())
    .then((r) => (r && r.success && r.enabled && r.site_key ? r.site_key : null))
    .catch(() => null);
  return configPromise;
};

let scriptPromise = null;
const loadScript = () => {
  scriptPromise ??= new Promise((resolve, reject) => {
    if (window.turnstile) return resolve();
    const s = document.createElement("script");
    s.src = "https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit";
    s.async = true;
    s.onload = () => resolve();
    s.onerror = () => {
      scriptPromise = null;
      reject(new Error("turnstile"));
    };
    document.head.appendChild(s);
  });
  return scriptPromise;
};

const Turnstile = ({ onToken, action, resetKey = 0 }) => {
  const box = useRef(null);
  const widgetId = useRef(null);
  const [siteKey, setSiteKey] = useState(null);
  const [failed, setFailed] = useState(false);

  useEffect(() => {
    let alive = true;
    loadConfig().then((k) => alive && setSiteKey(k));
    return () => {
      alive = false;
    };
  }, []);

  useEffect(() => {
    if (!siteKey || !box.current) return undefined;
    let alive = true;
    loadScript()
      .then(() => {
        if (!alive || !box.current) return;
        widgetId.current = window.turnstile.render(box.current, {
          sitekey: siteKey,
          action,
          callback: (t) => onToken(t),
          "expired-callback": () => onToken(""),
          "error-callback": () => {
            onToken("");
            setFailed(true);
          },
        });
      })
      .catch(() => alive && setFailed(true));
    return () => {
      alive = false;
      if (widgetId.current !== null && window.turnstile) window.turnstile.remove(widgetId.current);
      widgetId.current = null;
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [siteKey]);

  useEffect(() => {
    if (resetKey && widgetId.current !== null && window.turnstile) {
      onToken("");
      window.turnstile.reset(widgetId.current);
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [resetKey]);

  if (!siteKey) return null;
  return (
    <div>
      <div ref={box} />
      {failed && (
        <p className="text-[11px] text-[#B91C1C] mt-1">
          Verifikasi keamanan gagal dimuat. Muat ulang halaman atau periksa koneksi Anda.
        </p>
      )}
    </div>
  );
};

export default Turnstile;
