// Markdown sederhana untuk artikel. Aturannya sama dengan parseMarkdownBlocks()
// di backend/config/text.php: diproses per baris.

// Konten dari <textarea> memakai CRLF, sehingga harus dinormalisasi dulu.
export function normalizeNewlines(text) {
  return String(text ?? "").replace(/\r\n?/g, "\n");
}

export function splitParagraphs(text) {
  return normalizeNewlines(text)
    .split(/\n\s*\n/)
    .map((part) => part.trim())
    .filter(Boolean);
}

export function parseMarkdownBlocks(text) {
  const blocks = [];
  let paragraph = [];
  let openList = null;

  const flush = () => {
    if (paragraph.length) {
      blocks.push({ type: "p", text: paragraph.join(" ") });
      paragraph = [];
    }
  };
  const append = (type, item) => {
    flush();
    if (openList && openList.type === type) {
      openList.items.push(item);
    } else {
      openList = { type, items: [item] };
      blocks.push(openList);
    }
  };

  for (const raw of normalizeNewlines(text).split("\n")) {
    const line = raw.trim();
    let match;
    if (!line) {
      flush();
      openList = null;
    } else if ((match = line.match(/^(#{2,3})\s+(.*)$/))) {
      flush();
      openList = null;
      blocks.push({ type: match[1].length === 2 ? "h2" : "h3", text: match[2] });
    } else if ((match = line.match(/^>\s*(.*)$/))) {
      append("quote", match[1]);
    } else if ((match = line.match(/^[-*•]\s+(.*)$/))) {
      append("ul", match[1]);
    } else if ((match = line.match(/^\d{1,3}[.)]\s+(.*)$/))) {
      append("ol", match[1]);
    } else {
      openList = null;
      paragraph.push(line);
    }
  }
  flush();
  return blocks;
}
