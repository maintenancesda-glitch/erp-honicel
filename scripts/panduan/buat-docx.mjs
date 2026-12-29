import { readFileSync, writeFileSync, existsSync } from 'node:fs';
import path from 'node:path';
import {
  AlignmentType,
  BorderStyle,
  Document,
  HeadingLevel,
  ImageRun,
  LevelFormat,
  PageBreak,
  Paragraph,
  Packer,
  ShadingType,
  Table,
  TableCell,
  TableRow,
  TextRun,
  VerticalAlign,
  WidthType,
} from 'docx';

/**
 * Susun panduan pengguna (docs/panduan/*.md) menjadi satu berkas Word:
 *
 *   node scripts/panduan/buat-docx.mjs   ->  docs/PANDUAN_PENGGUNA_HONICEL_ERP.docx
 *
 * Mendukung: heading, paragraf, tebal/miring/inline code, tautan, gambar
 * (PNG disematkan + caption), tabel, blockquote, code block, daftar
 * berpoin/bernomor (prefix manual), dan garis pemisah.
 */

const PANDUAN_DIR = path.resolve('docs/panduan');
const IMAGES_DIR = path.resolve('docs/images');
const OUTPUT = path.resolve('docs/PANDUAN_PENGGUNA_HONICEL_ERP.docx');

const FILES = [
  'README.md',
  '01-masuk-dan-tampilan.md',
  '02-master-data.md',
  '03-penjualan.md',
  '04-pengadaan.md',
  '05-gudang-logistik.md',
  '06-perencanaan-produksi.md',
  '07-keuangan.md',
  '08-pengaturan-dan-hak-akses.md',
  '09-pertanyaan-umum.md',
];

const MAX_IMG_WIDTH = 600; // px (≈6,25 inci — muat di A4 dengan margin)

// ---------------------------------------------------------------------------
// util
// ---------------------------------------------------------------------------

/** Dimensi PNG dari header IHDR (semua gambar panduan berformat PNG). */
function pngSize(file) {
  const buf = readFileSync(file);
  return { width: buf.readUInt32BE(16), height: buf.readUInt32BE(20) };
}

// ---------------------------------------------------------------------------
// inline: **tebal**, *miring*, `code`, [tautan](url), ![gambar](path)
// ---------------------------------------------------------------------------

const INLINE_RE =
  /(`[^`]+`)|(!\[[^\]]*\]\([^)]+\))|(\*\*[^*]+\*\*)|(\[[^\]]+\]\([^)]+\))|(\*[^*\s][^*]*\*)/g;

function parseInline(text, base = {}) {
  const out = [];
  let last = 0;
  let m;
  INLINE_RE.lastIndex = 0;

  const pushText = (s, fmt = {}) => {
    if (s) out.push(new TextRun({ text: s, ...base, ...fmt }));
  };

  while ((m = INLINE_RE.exec(text)) !== null) {
    pushText(text.slice(last, m.index));
    last = INLINE_RE.lastIndex;
    const [full, code, img, bold, link, italic] = m;

    if (code) {
      pushText(code.slice(1, -1), { font: 'Consolas', size: base.size ?? 20, shading: { type: ShadingType.CLEAR, fill: 'EEF2F6' } });
    } else if (img) {
      // gambar inline — sisipkan sebagai teks alternatif (gambar blok ditangani parser)
      const alt = img.match(/^!\[([^\]]*)\]/)?.[1] ?? '';
      pushText(`[${alt}]`, { color: '666666', italics: true });
    } else if (bold) {
      pushText(bold.slice(2, -2), { bold: true });
    } else if (link) {
      const [, label, url] = link.match(/^\[([^\]]+)\]\(([^)]+)\)$/);
      pushText(label, { color: '0B86C2', underline: {} });
      pushText(` (${url})`, { color: '777777', size: (base.size ?? 20) - 2 });
    } else if (italic) {
      pushText(italic.slice(1, -1), { italics: true });
    }
  }
  pushText(text.slice(last));
  return out;
}

// ---------------------------------------------------------------------------
// blok markdown -> children docx
// ---------------------------------------------------------------------------

function isTableLine(line) {
  return /^\s*\|.*\|\s*$/.test(line);
}

function tableCells(line) {
  return line
    .trim()
    .replace(/^\|/, '')
    .replace(/\|$/, '')
    .split('|')
    .map((c) => c.trim());
}

function buildTable(lines) {
  const rows = lines.map((l, i) => tableCells(l)).filter((cells, i) => {
    // buang baris pemisah |---|---
    return !cells.every((c) => /^:?-{2,}:?$/.test(c));
  });

  const header = rows[0] ?? [];
  const body = rows.slice(1);
  const colCount = Math.max(header.length, ...body.map((r) => r.length));

  const makeRow = (cells, isHeader) =>
    new TableRow({
      tableHeader: isHeader,
      children: Array.from({ length: colCount }, (_, i) =>
        new TableCell({
          verticalAlign: VerticalAlign.CENTER,
          shading: isHeader ? { type: ShadingType.CLEAR, fill: '0B86C2' } : undefined,
          margins: { top: 60, bottom: 60, left: 100, right: 100 },
          children: [
            new Paragraph({
              children: parseInline(cells[i] ?? '', {
                bold: isHeader || undefined,
                color: isHeader ? 'FFFFFF' : '222222',
                size: 18,
              }),
            }),
          ],
        })
      ),
    });

  return new Table({
    width: { size: 100, type: WidthType.PERCENTAGE },
    rows: [makeRow(header, true), ...body.map((c) => makeRow(c, false))],
  });
}

function imageBlock(alt, target, mdDir) {
  let file = target.startsWith('../') ? path.resolve(mdDir, target) : path.resolve(IMAGES_DIR, target.replace(/^.*images\//, ''));
  if (!existsSync(file)) file = path.join(IMAGES_DIR, path.basename(target));
  if (!existsSync(file)) {
    return [new Paragraph({ children: parseInline(`*(gambar tidak ditemukan: ${target})*`, { italics: true, color: '999999' }) })];
  }
  const { width, height } = pngSize(file);
  const w = Math.min(width, MAX_IMG_WIDTH);
  const h = Math.round((height * w) / width);

  const children = [
    new Paragraph({
      alignment: AlignmentType.CENTER,
      spacing: { before: 120, after: 40 },
      children: [new ImageRun({ data: readFileSync(file), transformation: { width: w, height: h } })],
    }),
  ];
  if (alt) {
    children.push(
      new Paragraph({
        alignment: AlignmentType.CENTER,
        spacing: { after: 160 },
        children: [new TextRun({ text: alt, italics: true, color: '666666', size: 16 })],
      })
    );
  }
  return children;
}

function parseBlocks(md, mdDir) {
  const lines = md.split(/\r?\n/);
  const out = [];
  let i = 0;

  while (i < lines.length) {
    const line = lines[i];

    // 1. code block berpagar
    if (/^```/.test(line)) {
      const buf = [];
      i++;
      while (i < lines.length && !/^```/.test(lines[i])) buf.push(lines[i++]);
      i++;
      for (const code of buf) {
        out.push(
          new Paragraph({
            shading: { type: ShadingType.CLEAR, fill: 'F1F5F9' },
            spacing: { before: code === buf[0] ? 120 : 0, after: code === buf[buf.length - 1] ? 160 : 0, line: 260 },
            children: [new TextRun({ text: code || ' ', font: 'Consolas', size: 18 })],
          })
        );
      }
      continue;
    }

    // 2. gambar blok (penuh baris)
    const img = line.match(/^!\[([^\]]*)\]\(([^)]+)\)\s*$/);
    if (img) {
      out.push(...imageBlock(img[1], img[2], mdDir));
      i++;
      continue;
    }

    // 3. tabel
    if (isTableLine(line)) {
      const buf = [];
      while (i < lines.length && isTableLine(lines[i])) buf.push(lines[i++]);
      out.push(buildTable(buf));
      out.push(new Paragraph({ spacing: { after: 120 }, children: [] }));
      continue;
    }

    // 4. heading
    const h = line.match(/^(#{1,6})\s+(.*)$/);
    if (h) {
      const level = h[1].length;
      const text = h[2].trim();
      const heading =
        level === 1
          ? { heading: HeadingLevel.TITLE }
          : level === 2
            ? { heading: HeadingLevel.HEADING_1 }
            : level === 3
              ? { heading: HeadingLevel.HEADING_2 }
              : level === 4
                ? { heading: HeadingLevel.HEADING_3 }
                : { heading: HeadingLevel.HEADING_4 };
      out.push(
        new Paragraph({
          ...heading,
          spacing: { before: level <= 2 ? 280 : 200, after: 120 },
          children: parseInline(text, level === 1 ? { bold: true, size: 40, color: '0B86C2' } : { bold: true }),
        })
      );
      i++;
      continue;
    }

    // 5. garis pemisah
    if (/^-{3,}\s*$/.test(line)) {
      out.push(
        new Paragraph({
          spacing: { before: 120, after: 120 },
          border: { bottom: { color: 'CCCCCC', style: BorderStyle.SINGLE, size: 6, space: 1 } },
          children: [],
        })
      );
      i++;
      continue;
    }

    // 6. blockquote
    if (/^\s*>/.test(line)) {
      const buf = [];
      while (i < lines.length && /^\s*>/.test(lines[i])) {
        buf.push(lines[i++].replace(/^\s*>\s?/, ''));
      }
      const text = buf.join(' ').trim();
      if (text) {
        out.push(
          new Paragraph({
            spacing: { before: 80, after: 80, line: 300 },
            indent: { left: 360 },
            border: { left: { color: '0B86C2', style: BorderStyle.SINGLE, size: 18, space: 12 } },
            shading: { type: ShadingType.CLEAR, fill: 'F4F9FC' },
            children: parseInline(text, { color: '334155' }),
          })
        );
      }
      continue;
    }

    // 7. daftar berpoin / bernomor
    const li = line.match(/^(\s*)([-*]|\d+\.)\s+(.*)$/);
    if (li) {
      const items = [];
      while (i < lines.length) {
        const m = lines[i].match(/^(\s*)([-*]|\d+\.)\s+(.*)$/);
        if (!m) break;
        items.push({ indent: m[1].length, ordered: /^\d+\./.test(m[2]), num: parseInt(m[2], 10), text: m[3] });
        i++;
        // sambungan baris (wrap) untuk item terakhir
        while (i < lines.length && /^\s{2,}\S/.test(lines[i]) && !/^\s*([-*]|\d+\.)\s/.test(lines[i])) {
          items[items.length - 1].text += ' ' + lines[i++].trim();
        }
      }
      for (const it of items) {
        const level = Math.min(Math.floor(it.indent / 2), 3);
        out.push(
          new Paragraph({
            ...(it.ordered ? {} : { numbering: { reference: 'panduan-bullets', level } }),
            spacing: { before: 30, after: 30, line: 300 },
            indent: it.ordered ? { left: 360 + level * 360 } : undefined,
            children: [
              ...(it.ordered ? [new TextRun({ text: `${it.num}. ` })] : []),
              ...parseInline(it.text),
            ],
          })
        );
      }
      continue;
    }

    // 8. paragraf biasa (gabung baris yang berdekatan)
    if (line.trim() === '') {
      i++;
      continue;
    }
    const buf = [line.trim()];
    i++;
    while (
      i < lines.length &&
      lines[i].trim() !== '' &&
      !/^(#{1,6}\s|```|\s*>|\s*([-*]|\d+\.)\s|\s*\|)/.test(lines[i]) &&
      !/^!\[[^\]]*\]\([^)]+\)\s*$/.test(lines[i])
    ) {
      buf.push(lines[i++].trim());
    }
    out.push(
      new Paragraph({
        spacing: { after: 140, line: 320 },
        alignment: AlignmentType.JUSTIFIED,
        children: parseInline(buf.join(' ')),
      })
    );
  }

  return out;
}

// ---------------------------------------------------------------------------
// susun dokumen
// ---------------------------------------------------------------------------

const children = [];

for (const name of FILES) {
  const file = path.join(PANDUAN_DIR, name);
  if (!existsSync(file)) {
    console.warn(`  [LEWAT] ${name} tidak ada`);
    continue;
  }
  const md = readFileSync(file, 'utf8');
  children.push(...parseBlocks(md, PANDUAN_DIR));
  if (name !== FILES[FILES.length - 1]) {
    children.push(new Paragraph({ children: [new PageBreak()] }));
  }
  console.log(`  [OK] ${name}`);
}

const doc = new Document({
  creator: 'Honicel ERP',
  title: 'Panduan Pengguna Honicel ERP',
  description: 'Panduan lengkap penggunaan Honicel ERP untuk seluruh peran.',
  styles: {
    default: {
      document: { run: { font: 'Calibri', size: 21, color: '1F2937' } },
    },
    paragraphStyles: [
      {
        id: 'Title',
        name: 'Title',
        basedOn: 'Normal',
        next: 'Normal',
        quickFormat: true,
        run: { size: 44, bold: true, color: '0B86C2', font: 'Calibri Light' },
        paragraph: { spacing: { before: 0, after: 240 }, alignment: AlignmentType.CENTER },
      },
      {
        id: 'Heading1',
        name: 'Heading 1',
        basedOn: 'Normal',
        next: 'Normal',
        quickFormat: true,
        run: { size: 32, bold: true, color: '0B86C2', font: 'Calibri Light' },
        paragraph: { spacing: { before: 320, after: 160 }, keepNext: true },
      },
      {
        id: 'Heading2',
        name: 'Heading 2',
        basedOn: 'Normal',
        next: 'Normal',
        quickFormat: true,
        run: { size: 26, bold: true, color: '0F172A' },
        paragraph: { spacing: { before: 240, after: 120 }, keepNext: true },
      },
      {
        id: 'Heading3',
        name: 'Heading 3',
        basedOn: 'Normal',
        next: 'Normal',
        quickFormat: true,
        run: { size: 22, bold: true, color: '334155' },
        paragraph: { spacing: { before: 200, after: 100 }, keepNext: true },
      },
    ],
  },
  numbering: {
    config: [
      {
        reference: 'panduan-bullets',
        levels: [
          { level: 0, format: LevelFormat.BULLET, text: '•', alignment: AlignmentType.LEFT, style: { paragraph: { indent: { left: 480, hanging: 240 } } } },
          { level: 1, format: LevelFormat.BULLET, text: '–', alignment: AlignmentType.LEFT, style: { paragraph: { indent: { left: 840, hanging: 240 } } } },
          { level: 2, format: LevelFormat.BULLET, text: '◦', alignment: AlignmentType.LEFT, style: { paragraph: { indent: { left: 1200, hanging: 240 } } } },
          { level: 3, format: LevelFormat.BULLET, text: '•', alignment: AlignmentType.LEFT, style: { paragraph: { indent: { left: 1560, hanging: 240 } } } },
        ],
      },
    ],
  },
  sections: [
    {
      properties: {
        page: {
          size: { width: 11906, height: 16838 }, // A4
          margin: { top: 1440, right: 1440, bottom: 1440, left: 1440 },
        },
      },
      children,
    },
  ],
});

const buf = await Packer.toBuffer(doc);
writeFileSync(OUTPUT, buf);
console.log(`\nTersimpan: ${OUTPUT} (${(buf.length / 1024).toFixed(0)} KB)`);
