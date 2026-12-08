// Guards for URLs that come from the CMS (admin-editable data).
// React does not block `javascript:` URLs in href/src, so a malicious or
// mistaken value could run script on the public site. Only http(s) is allowed.

export function safeHttpUrl(value) {
  if (typeof value !== "string" || value.trim() === "") return null;
  try {
    const url = new URL(value.trim(), window.location.origin);
    return url.protocol === "http:" || url.protocol === "https:" ? url.href : null;
  } catch {
    return null;
  }
}

const MAP_HOSTS = new Set(["www.google.com", "google.com", "maps.google.com"]);

export function safeMapsEmbedUrl(value) {
  const href = safeHttpUrl(value);
  if (!href) return null;
  const url = new URL(href);
  return url.protocol === "https:" && MAP_HOSTS.has(url.hostname) ? href : null;
}
