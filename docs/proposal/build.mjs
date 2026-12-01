// Builds the proposal as PDF (HTML printed by Chrome) and Word (.docx) from content.mjs.
// Run: node docs/proposal/build.mjs   Output: docs/proposal/
import { readFileSync, writeFileSync, mkdirSync } from 'node:fs';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { chromium } from 'playwright';
import { PDFDocument } from 'pdf-lib';
import * as D from 'docx';
import { meta, blocks } from './content.mjs';

const here = fileURLToPath(new URL('.', import.meta.url));
const out = here;

const fileBase = 'Perfect-LPG-Proposal';
const C = { green: '0B3D2E', green2: '14684B', gold: 'E0A82E', ink: '1F2937', mut: '5B6472', line: 'D9E2DC', tint: 'EEF5F1', gold2: 'FFF6E0' };
const png = (n) => here + 'screens/' + n + '.png';
const pngSize = (n) => { const b = readFileSync(png(n)); return { w: b.readUInt32BE(16), h: b.readUInt32BE(20) }; };

// Number the sections.
let sec = 0;
const items = blocks.map((b) => (b.h1 ? { ...b, num: ++sec } : b));
const toc = items.filter((b) => b.h1).map((b) => `${b.num}. ${b.h1}`);

// ---------------------------------------------------------------- HTML / PDF
const esc = (s) => String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
const inline = (s) => esc(s).replace(/\*\*(.+?)\*\*/g, '<b>$1</b>');

function htmlBlock(b) {
  if (b.h1) return `<section class="h1"><div class="kicker">Section ${b.num}</div><h1>${esc(b.h1)}</h1></section>`;
  if (b.h2) return `<h2>${esc(b.h2)}</h2>`;
  if (b.p) return `<p>${inline(b.p)}</p>`;
  if (b.bullets) return `<ul>${b.bullets.map((x) => `<li>${inline(x)}</li>`).join('')}</ul>`;
  if (b.table) {
    const cols = b.table.widths ? `<colgroup>${b.table.widths.map((w) => `<col style="width:${w}%">`).join('')}</colgroup>` : '';
    return `<table>${cols}<thead><tr>${b.table.head.map((h) => `<th>${esc(h)}</th>`).join('')}</tr></thead><tbody>${b.table.rows.map((r) => `<tr>${r.map((c, i) => `<td${i === 0 ? ' class="first"' : ''}>${inline(c)}</td>`).join('')}</tr>`).join('')}</tbody></table>`;
  }
  if (b.cards) return `<div class="cards ${b.numbers ? 'nums' : ''}">${b.cards.map((c) => `<div class="card"><b>${esc(c.t)}</b><span>${esc(c.d)}</span></div>`).join('')}</div>`;
  if (b.img) {
    const w = b.width || 100;
    return `<figure style="width:${w}%"><div class="frame"><img src="${pathToFileURL(png(b.img))}"></div><figcaption>${esc(b.caption)}</figcaption></figure>`;
  }
  if (b.steps) return `<div class="steps">${b.steps.map((s, i) => `<div class="step"><div class="n">${i + 1}</div><div><div class="st">${esc(s.t)} <span>${esc(s.w)}</span></div><div>${esc(s.d)}</div></div></div>`).join('')}</div>`;
  if (b.callout) return `<div class="callout"><b>${esc(b.callout.t)}</b><p>${esc(b.callout.d)}</p></div>`;
  if (b.contact) {
    const c = meta.contact;
    return `<div class="contact"><div class="ct">Contact us</div><div class="cg"><div><span>Company</span>${esc(meta.preparedBy)}</div><div><span>Phone / WhatsApp</span>${esc(c.phone)}</div><div><span>Email</span>${esc(c.email)}</div><div><span>Website</span>${esc(c.web)}</div><div class="wide"><span>Address</span>${esc(c.address)}</div></div></div>`;
  }
  return '';
}

const css = `
@page{size:A4;margin:18mm 16mm 18mm 16mm}
@page :first{margin:0}
*{box-sizing:border-box}
body{margin:0;font-family:"Segoe UI",Calibri,Arial,sans-serif;color:#${C.ink};font-size:10.5pt;line-height:1.55;-webkit-print-color-adjust:exact;print-color-adjust:exact}
.cover{height:297mm;width:210mm;background:linear-gradient(155deg,#072a20 0%,#0b3d2e 45%,#14684b 100%);color:#fff;position:relative;overflow:hidden;page-break-after:always}
.cover .ring{position:absolute;right:-60mm;top:-40mm;width:170mm;height:170mm;border-radius:50%;border:18mm solid rgba(224,168,46,.13)}
.cover .ring2{position:absolute;right:20mm;bottom:40mm;width:60mm;height:60mm;border-radius:50%;background:rgba(255,255,255,.04)}
.cover .in{position:absolute;left:20mm;right:20mm;top:48mm}
.cover .tag{display:inline-block;border:1px solid #${C.gold};color:#${C.gold};letter-spacing:3px;font-weight:700;font-size:9.5pt;padding:4px 12px;border-radius:20px}
.cover .brand{font-size:44pt;font-weight:800;line-height:1.05;margin:16mm 0 4mm}
.cover .brand span{color:#${C.gold}}
.cover .title{font-size:19pt;font-weight:600;max-width:150mm;line-height:1.3}
.cover .sub{font-size:12pt;opacity:.85;max-width:140mm;margin-top:6mm}
.cover .bar{width:30mm;height:3px;background:#${C.gold};margin:10mm 0}
.cover .foot{position:absolute;left:20mm;right:20mm;bottom:22mm;display:flex;gap:10mm;border-top:1px solid rgba(255,255,255,.25);padding-top:6mm;font-size:10pt}
.cover .foot div span{display:block;color:#${C.gold};font-size:8pt;letter-spacing:1.5px;text-transform:uppercase;margin-bottom:2px}
.toc h1{font-size:22pt;color:#${C.green};margin:0 0 6mm;border-bottom:3px solid #${C.gold};padding-bottom:3mm}
.toc ol{list-style:none;padding:0;margin:0;counter-reset:none}
.toc li{display:flex;align-items:center;gap:5mm;padding:3.2mm 0;border-bottom:1px solid #${C.line};font-size:12pt}
.toc li b{display:inline-flex;width:9mm;height:9mm;border-radius:50%;background:#${C.green};color:#fff;align-items:center;justify-content:center;font-size:10pt}
.toc{page-break-after:always}
section.h1{page-break-before:always;margin-bottom:4mm}
section.h1 .kicker{color:#${C.gold};font-weight:700;letter-spacing:2px;text-transform:uppercase;font-size:9pt}
h1{font-size:22pt;color:#${C.green};margin:1mm 0 0;padding-bottom:3mm;border-bottom:3px solid #${C.gold}}
h2{font-size:14pt;color:#${C.green};margin:9mm 0 2mm;page-break-after:avoid;border-left:4px solid #${C.gold};padding-left:3mm}
p{margin:2mm 0 3mm}
ul{margin:2mm 0 4mm;padding-left:0;list-style:none}
li{position:relative;padding-left:6mm;margin:1.4mm 0}
li:before{content:"";position:absolute;left:1mm;top:2.1mm;width:2.2mm;height:2.2mm;border-radius:50%;background:#${C.green2}}
table{width:100%;border-collapse:collapse;margin:3mm 0 5mm;font-size:9.6pt;page-break-inside:auto}
tr{page-break-inside:avoid}
th{background:#${C.green};color:#fff;text-align:left;padding:2.4mm 3mm;font-weight:600}
td{padding:2.2mm 3mm;border-bottom:1px solid #${C.line};vertical-align:top}
tbody tr:nth-child(even) td{background:#f6faf8}
td.first{font-weight:600;color:#${C.green}}
.cards{display:grid;grid-template-columns:1fr 1fr;gap:3.5mm;margin:4mm 0 5mm}
.card{border:1px solid #${C.line};border-left:4px solid #${C.green2};border-radius:2mm;padding:3mm 4mm;page-break-inside:avoid;background:#fff}
.card b{display:block;color:#${C.green};font-size:11pt;margin-bottom:1mm}
.card span{color:#${C.mut};font-size:9.6pt}
.cards.nums{grid-template-columns:repeat(4,1fr)}
.cards.nums .card{border-left:0;border-top:4px solid #${C.gold};text-align:center;background:#${C.tint}}
.cards.nums .card b{font-size:20pt;line-height:1.2}
figure{margin:4mm auto 5mm;page-break-inside:avoid;text-align:center}
.frame{display:inline-block;max-width:100%;border:1px solid #${C.line};border-radius:2.5mm;overflow:hidden;box-shadow:0 1.5mm 4mm rgba(11,61,46,.12)}
figure img{display:block;max-width:100%;max-height:112mm;width:auto;height:auto}
figcaption{text-align:center;color:#${C.mut};font-size:8.8pt;margin-top:2mm;font-style:italic}
.steps{margin:4mm 0}
.step{display:flex;gap:4mm;padding:3mm 0;border-bottom:1px dashed #${C.line};page-break-inside:avoid}
.step .n{flex:0 0 9mm;height:9mm;border-radius:50%;background:#${C.gold};color:#fff;font-weight:700;display:flex;align-items:center;justify-content:center}
.step .st{font-weight:700;color:#${C.green}}
.step .st span{font-weight:600;color:#${C.gold};font-size:9pt;margin-left:2mm}
.callout{background:#${C.green};color:#fff;border-radius:3mm;padding:6mm 7mm;margin:6mm 0;page-break-inside:avoid}
.callout b{font-size:14pt;color:#${C.gold}}
.callout p{margin:2mm 0 0}
.contact{border:1px solid #${C.line};border-radius:3mm;padding:5mm 6mm;page-break-inside:avoid;background:#${C.tint}}
.contact .ct{font-weight:700;color:#${C.green};font-size:13pt;margin-bottom:3mm}
.contact .cg{display:grid;grid-template-columns:1fr 1fr;gap:3mm}
.contact .cg .wide{grid-column:1/3}
.contact span{display:block;font-size:8pt;color:#${C.mut};text-transform:uppercase;letter-spacing:1px}
`;

const cover = `<div class="cover"><div class="ring"></div><div class="ring2"></div><div class="in">
<div class="tag">${esc(meta.docType.toUpperCase())}</div>
<div class="brand">Perfect <span>LPG</span></div>
<div class="title">${esc(meta.title)}</div>
<div class="bar"></div>
<div class="sub">${esc(meta.subtitle)}</div></div>
<div class="foot"><div><span>Prepared for</span>${esc(meta.preparedFor)}</div><div><span>Prepared by</span>${esc(meta.preparedBy)}</div><div><span>Date</span>${esc(meta.date)}</div></div></div>`;
const tocHtml = `<div class="toc"><h1>Contents</h1><ol>${toc.map((t, i) => `<li><b>${i + 1}</b>${esc(t.replace(/^\d+\. /, ''))}</li>`).join('')}</ol></div>`;
const html = `<!doctype html><html><head><meta charset="utf-8"><title>${esc(meta.product)} — ${esc(meta.docType)}</title><style>${css}</style></head><body>${cover}${tocHtml}${items.map(htmlBlock).join('\n')}</body></html>`;
writeFileSync(here + 'proposal.html', html);

const browser = await chromium.launch({ channel: 'chrome' });
const page = await browser.newPage();
await page.goto(pathToFileURL(here + 'proposal.html').href, { waitUntil: 'load' });
const foot = `<div style="width:100%;font-family:Segoe UI,Arial;font-size:7.5pt;color:#8a929c;padding:0 16mm;display:flex;justify-content:space-between"><span>${esc(meta.product)} · ${esc(meta.docType)}</span><span><span class="pageNumber"></span> / <span class="totalPages"></span></span></div>`;
// Print the cover without the footer and the rest with it, then join them.
const pdfOpt = { format: 'A4', printBackground: true, preferCSSPageSize: true };
const coverPdf = await page.pdf({ ...pdfOpt, pageRanges: '1' });
const bodyPdf = await page.pdf({ ...pdfOpt, pageRanges: '2-', displayHeaderFooter: true, headerTemplate: '<span></span>', footerTemplate: foot });
await browser.close();
const merged = await PDFDocument.create();
for (const part of [coverPdf, bodyPdf]) {
  const src = await PDFDocument.load(part);
  (await merged.copyPages(src, src.getPageIndices())).forEach((p) => merged.addPage(p));
}
merged.setTitle(`${meta.product} — ${meta.docType}`);
merged.setAuthor(meta.preparedBy);
writeFileSync(out + fileBase + '.pdf', await merged.save());
console.log('PDF written');

// ---------------------------------------------------------------- Word (.docx)
const FONT = 'Calibri';
const CONTENT_TW = 11906 - 2 * 1000; // A4 width minus margins, in twips
const CONTENT_PX = Math.round((CONTENT_TW / 1440) * 96);
const noBorder = { style: D.BorderStyle.NONE, size: 0, color: 'FFFFFF' };
const noBorders = { top: noBorder, bottom: noBorder, left: noBorder, right: noBorder, insideHorizontal: noBorder, insideVertical: noBorder };
const thin = { style: D.BorderStyle.SINGLE, size: 4, color: C.line };

function runs(text, opt = {}) {
  return String(text).split(/(\*\*.+?\*\*)/).filter(Boolean).map((s) => s.startsWith('**') ? new D.TextRun({ text: s.slice(2, -2), bold: true, ...opt }) : new D.TextRun({ text: s, ...opt }));
}
const para = (text, opt = {}, popt = {}) => new D.Paragraph({ children: runs(text, opt), spacing: { after: 120, line: 290 }, ...popt });
const cell = (children, o = {}) => new D.TableCell({ children: Array.isArray(children) ? children : [children], margins: { top: 90, bottom: 90, left: 140, right: 140 }, ...o });
const pct = (w) => ({ size: w, type: D.WidthType.PERCENTAGE });

function docxTable(t) {
  const widths = t.widths || t.head.map(() => Math.floor(100 / t.head.length));
  const head = new D.TableRow({ tableHeader: true, cantSplit: true, children: t.head.map((h, i) => cell(para(h, { bold: true, color: 'FFFFFF', size: 20 }, { spacing: { after: 0 } }), { shading: { type: D.ShadingType.CLEAR, color: 'auto', fill: C.green }, width: pct(widths[i]) })) });
  const rows = t.rows.map((r, ri) => new D.TableRow({ cantSplit: true, children: r.map((c, i) => cell(para(c, { size: 19, ...(i === 0 ? { bold: true, color: C.green } : {}) }, { spacing: { after: 0, line: 270 } }), { width: pct(widths[i]), shading: ri % 2 ? { type: D.ShadingType.CLEAR, color: 'auto', fill: 'F6FAF8' } : undefined })) }));
  return [new D.Table({ width: pct(100), rows: [head, ...rows], borders: { top: thin, bottom: thin, left: noBorder, right: noBorder, insideHorizontal: thin, insideVertical: noBorder } }), new D.Paragraph({ spacing: { after: 120 } })];
}

function docxCards(b) {
  const per = b.numbers ? 4 : 2;
  const rows = [];
  for (let i = 0; i < b.cards.length; i += per) {
    const slice = b.cards.slice(i, i + per);
    while (slice.length < per) slice.push(null);
    rows.push(new D.TableRow({ cantSplit: true, children: slice.map((c) => c ? cell([
      new D.Paragraph({ alignment: b.numbers ? D.AlignmentType.CENTER : D.AlignmentType.LEFT, spacing: { after: 40 }, children: [new D.TextRun({ text: c.t, bold: true, color: C.green, size: b.numbers ? 36 : 22 })] }),
      new D.Paragraph({ alignment: b.numbers ? D.AlignmentType.CENTER : D.AlignmentType.LEFT, spacing: { after: 0, line: 260 }, children: [new D.TextRun({ text: c.d, color: C.mut, size: 18 })] }),
    ], { width: pct(100 / per), shading: { type: D.ShadingType.CLEAR, color: 'auto', fill: b.numbers ? C.tint : 'FFFFFF' },
      borders: b.numbers ? { top: { style: D.BorderStyle.SINGLE, size: 24, color: C.gold }, bottom: thin, left: { style: D.BorderStyle.SINGLE, size: 24, color: 'FFFFFF' }, right: { style: D.BorderStyle.SINGLE, size: 24, color: 'FFFFFF' } }
        : { left: { style: D.BorderStyle.SINGLE, size: 24, color: C.green2 }, top: thin, bottom: thin, right: { style: D.BorderStyle.SINGLE, size: 24, color: 'FFFFFF' } } }) : cell(new D.Paragraph(''), { width: pct(100 / per) })) }));
  }
  return [new D.Table({ width: pct(100), rows, borders: noBorders }), new D.Paragraph({ spacing: { after: 120 } })];
}

function docxImage(b) {
  const { w, h } = pngSize(b.img);
  const width = Math.round(CONTENT_PX * (b.width || 100) / 100);
  const height = Math.round(width * h / w);
  return [
    new D.Paragraph({ alignment: D.AlignmentType.CENTER, keepNext: true, spacing: { before: 120, after: 60 }, children: [new D.ImageRun({ type: 'png', data: readFileSync(png(b.img)), transformation: { width, height }, outline: { type: 'solidFill', solidFillType: 'rgb', value: C.line } })] }),
    new D.Paragraph({ alignment: D.AlignmentType.CENTER, spacing: { after: 200 }, children: [new D.TextRun({ text: b.caption, italics: true, color: C.mut, size: 17 })] }),
  ];
}

function docxBlock(b) {
  if (b.h1) return [
    new D.Paragraph({ pageBreakBefore: true, spacing: { after: 0 }, children: [new D.TextRun({ text: `SECTION ${b.num}`, bold: true, color: C.gold, size: 18, characterSpacing: 40 })] }),
    new D.Paragraph({ heading: D.HeadingLevel.HEADING_1, spacing: { after: 200 }, border: { bottom: { style: D.BorderStyle.SINGLE, size: 18, color: C.gold, space: 6 } }, children: [new D.TextRun({ text: b.h1 })] }),
  ];
  if (b.h2) return [new D.Paragraph({ heading: D.HeadingLevel.HEADING_2, keepNext: true, spacing: { before: 280, after: 100 }, border: { left: { style: D.BorderStyle.SINGLE, size: 24, color: C.gold, space: 8 } }, children: [new D.TextRun({ text: b.h2 })] })];
  if (b.p) return [para(b.p)];
  if (b.bullets) return b.bullets.map((x) => new D.Paragraph({ numbering: { reference: 'dots', level: 0 }, spacing: { after: 60, line: 280 }, children: runs(x) }));
  if (b.table) return docxTable(b.table);
  if (b.cards) return docxCards(b);
  if (b.img) return docxImage(b);
  if (b.steps) return docxTable({ head: ['Step', 'Timing', 'Activities'], widths: [26, 16, 58], rows: b.steps.map((s, i) => [`${i + 1}. ${s.t}`, s.w, s.d]) });
  if (b.callout) return [new D.Table({ width: pct(100), borders: noBorders, rows: [new D.TableRow({ children: [cell([
    new D.Paragraph({ spacing: { after: 80 }, children: [new D.TextRun({ text: b.callout.t, bold: true, color: C.gold, size: 28 })] }),
    new D.Paragraph({ spacing: { after: 0 }, children: [new D.TextRun({ text: b.callout.d, color: 'FFFFFF' })] }),
  ], { shading: { type: D.ShadingType.CLEAR, color: 'auto', fill: C.green }, margins: { top: 240, bottom: 240, left: 300, right: 300 } })] })] }), new D.Paragraph({ spacing: { after: 160 } })];
  if (b.contact) {
    const c = meta.contact;
    const rows = [['Company', meta.preparedBy], ['Phone / WhatsApp', c.phone], ['Email', c.email], ['Website', c.web], ['Address', c.address]];
    return [
      new D.Paragraph({ heading: D.HeadingLevel.HEADING_2, spacing: { before: 200, after: 100 }, children: [new D.TextRun('Contact us')] }),
      new D.Table({ width: pct(100), borders: { top: thin, bottom: thin, left: noBorder, right: noBorder, insideHorizontal: thin, insideVertical: noBorder },
        rows: rows.map(([k, v]) => new D.TableRow({ children: [
          cell(para(k, { bold: true, color: C.green }, { spacing: { after: 0 } }), { width: pct(30), shading: { type: D.ShadingType.CLEAR, color: 'auto', fill: C.tint } }),
          cell(para(v, {}, { spacing: { after: 0 } }), { width: pct(70) }),
        ] })) }),
    ];
  }
  return [];
}

const coverCell = (children) => cell(children, { shading: { type: D.ShadingType.CLEAR, color: 'auto', fill: C.green }, margins: { top: 500, bottom: 500, left: 600, right: 600 } });
const T = (text, o = {}) => new D.TextRun({ text, color: 'FFFFFF', ...o });
const coverTable = new D.Table({ width: pct(100), borders: noBorders, rows: [
  new D.TableRow({ height: { value: 15300, rule: D.HeightRule.EXACT }, children: [coverCell([
    new D.Paragraph({ spacing: { before: 1400, after: 600 }, children: [T(meta.docType.toUpperCase(), { color: C.gold, bold: true, size: 20, characterSpacing: 60 })] }),
    new D.Paragraph({ spacing: { after: 200 }, children: [T('Perfect ', { bold: true, size: 96 }), T('LPG', { bold: true, size: 96, color: C.gold })] }),
    new D.Paragraph({ spacing: { after: 400 }, border: { bottom: { style: D.BorderStyle.SINGLE, size: 18, color: C.gold, space: 12 } }, children: [T(meta.title, { size: 38, bold: true })] }),
    new D.Paragraph({ spacing: { after: 5200, line: 320 }, children: [T(meta.subtitle, { size: 24 })] }),
    ...[['PREPARED FOR', meta.preparedFor], ['PREPARED BY', meta.preparedBy], ['DATE', meta.date]].flatMap(([k, v]) => [
      new D.Paragraph({ spacing: { after: 0 }, children: [T(k, { color: C.gold, size: 16, bold: true, characterSpacing: 30 })] }),
      new D.Paragraph({ spacing: { after: 160 }, children: [T(v, { size: 22 })] }),
    ]),
  ])] }),
] });

const tocDocx = [
  new D.Paragraph({ heading: D.HeadingLevel.HEADING_1, spacing: { after: 240 }, border: { bottom: { style: D.BorderStyle.SINGLE, size: 18, color: C.gold, space: 6 } }, children: [new D.TextRun('Contents')] }),
  ...toc.map((t, i) => new D.Paragraph({ spacing: { before: 60, after: 60 }, border: { bottom: { style: D.BorderStyle.SINGLE, size: 4, color: C.line, space: 6 } }, children: [new D.TextRun({ text: `${i + 1}   `, bold: true, color: C.gold, size: 24 }), new D.TextRun({ text: t.replace(/^\d+\. /, ''), size: 24 })] })),
];

const margins = { top: 1000, bottom: 1000, left: 1000, right: 1000 };
const doc = new D.Document({
  creator: meta.preparedBy, title: `${meta.product} — ${meta.docType}`, description: meta.title,
  styles: {
    default: { document: { run: { font: FONT, size: 21, color: C.ink } } },
    paragraphStyles: [
      { id: 'Heading1', name: 'Heading 1', basedOn: 'Normal', next: 'Normal', quickFormat: true, run: { font: FONT, size: 44, bold: true, color: C.green } },
      { id: 'Heading2', name: 'Heading 2', basedOn: 'Normal', next: 'Normal', quickFormat: true, run: { font: FONT, size: 28, bold: true, color: C.green } },
    ],
  },
  numbering: { config: [{ reference: 'dots', levels: [{ level: 0, format: D.LevelFormat.BULLET, text: '●', alignment: D.AlignmentType.LEFT, style: { run: { color: C.green2, size: 14 }, paragraph: { indent: { left: 400, hanging: 260 } } } }] }] },
  sections: [
    { properties: { page: { size: { width: 11906, height: 16838 }, margin: { top: 600, bottom: 600, left: 600, right: 600 } } }, children: [coverTable] },
    {
      properties: { page: { size: { width: 11906, height: 16838 }, margin: margins, pageNumbers: { start: 2 } } },
      footers: { default: new D.Footer({ children: [new D.Paragraph({ tabStops: [{ type: D.TabStopType.RIGHT, position: CONTENT_TW }], children: [
        new D.TextRun({ text: `${meta.product} · ${meta.docType}`, color: '8A929C', size: 15 }), new D.TextRun({ children: ['\t', D.PageNumber.CURRENT, ' / ', D.PageNumber.TOTAL_PAGES], color: '8A929C', size: 15 }),
      ] })] }) },
      children: [...tocDocx, ...items.flatMap(docxBlock)],
    },
  ],
});
writeFileSync(out + fileBase + '.docx', await D.Packer.toBuffer(doc));
console.log('DOCX written');
