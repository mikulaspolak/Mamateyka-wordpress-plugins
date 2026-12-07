// Converts one month of the "INT <MONTH> <YEAR>.docx" Mass-intentions table into the plugin's CSV format.
// Usage: node docx-to-csv.mjs "<path to docx>" ["<output csv>"]
// No npm dependencies: it only needs Node's built-in modules.

import fs from "node:fs";
import path from "node:path";
import zlib from "node:zlib";
import { fileURLToPath } from "node:url";

const scriptDir = path.dirname(fileURLToPath(import.meta.url));
const inputPath = process.argv[2];

if (!inputPath) {
  console.error('Usage: node docx-to-csv.mjs "<path to docx>" ["<output csv>"]');
  process.exit(2);
}

const MONTHS = ["január", "február", "marec", "apríl", "máj", "jún", "júl", "august", "september", "október", "november", "december"];
const WEEKDAYS = ["nedeľa", "pondelok", "utorok", "streda", "štvrtok", "piatok", "sobota"]; // Date#getUTCDay() order
const HEADER = ["datum", "nazov_dna", "typ_slavenia", "nazov_slavenia", "cas", "umysel", "milodar", "knaz"];

// Typos found in the document; every correction is listed in the report.
const TEXT_FIXES = new Map([["Michala. Máriu", "Michala, Máriu"]]);

const problems = [];
const notes = [];

function readEntry(buffer, wanted) {
  const eocd = buffer.lastIndexOf(Buffer.from([0x50, 0x4b, 0x05, 0x06]));
  if (eocd < 0) throw new Error("Not a ZIP/DOCX file.");
  const count = buffer.readUInt16LE(eocd + 10);
  let pointer = buffer.readUInt32LE(eocd + 16);

  for (let i = 0; i < count; i += 1) {
    const method = buffer.readUInt16LE(pointer + 10);
    const compressedSize = buffer.readUInt32LE(pointer + 20);
    const nameLength = buffer.readUInt16LE(pointer + 28);
    const extraLength = buffer.readUInt16LE(pointer + 30);
    const commentLength = buffer.readUInt16LE(pointer + 32);
    const localOffset = buffer.readUInt32LE(pointer + 42);
    const name = buffer.toString("utf8", pointer + 46, pointer + 46 + nameLength);
    if (name === wanted) {
      const start = localOffset + 30 + buffer.readUInt16LE(localOffset + 26) + buffer.readUInt16LE(localOffset + 28);
      const data = buffer.subarray(start, start + compressedSize);
      return (method === 0 ? data : zlib.inflateRawSync(data)).toString("utf8");
    }
    pointer += 46 + nameLength + extraLength + commentLength;
  }
  throw new Error(`Missing entry in document: ${wanted}`);
}

function decodeEntities(text) {
  return text
    .replace(/&#x([0-9a-f]+);/gi, (_, hex) => String.fromCodePoint(parseInt(hex, 16)))
    .replace(/&#(\d+);/g, (_, dec) => String.fromCodePoint(parseInt(dec, 10)))
    .replace(/&lt;/g, "<")
    .replace(/&gt;/g, ">")
    .replace(/&quot;/g, '"')
    .replace(/&apos;/g, "'")
    .replace(/&amp;/g, "&");
}

const clean = (value) => value.replace(/[\s\u00a0]+/g, " ").trim();

// Paragraph texts of one table cell.
function cellParagraphs(cellXml) {
  return [...cellXml.matchAll(/<w:p[ >][\s\S]*?<\/w:p>/g)].map((paragraph) =>
    decodeEntities(
      [...paragraph[0].matchAll(/<w:t(?:\s[^>]*)?>([\s\S]*?)<\/w:t>|<w:tab\/>/g)].map((match) => (match[1] === undefined ? " " : match[1])).join(""),
    ),
  );
}

// "za + manžela" -> "Za † manžela": the cross is typed as "+" in the document.
function normalizeIntention(text) {
  let value = clean(text);
  if (!value) return "";
  const fixed = [...TEXT_FIXES].reduce((current, [from, to]) => (current.includes(from) ? current.replace(from, to) : current), value);
  if (fixed !== value) notes.push(`"${value}" -> "${fixed}"`);
  value = fixed.replace(/(^|\s)\+(?=\s|$)/g, "$1†");
  return value.charAt(0).toLocaleUpperCase("sk") + value.slice(1);
}

const documentXml = readEntry(fs.readFileSync(inputPath), "word/document.xml");
const rows = [...documentXml.matchAll(/<w:tr[ >][\s\S]*?<\/w:tr>/g)].map((row) =>
  [...row[0].matchAll(/<w:tc>[\s\S]*?<\/w:tc>/g)].map((cell) => cellParagraphs(cell[0])),
);

let year = null;
let month = null;
const titleText = rows.flat(2).find((text) => /na mesiac/.test(text));
const title = titleText && /na mesiac (\S+) (\d{4})/.exec(titleText);
if (title) {
  month = MONTHS.findIndex((name) => name.normalize("NFD").replace(/[\u0300-\u036f]/g, "") === title[1].normalize("NFD").replace(/[\u0300-\u036f]/g, "").toLowerCase()) + 1;
  year = Number(title[2]);
}
if (!year || month < 1) {
  console.error("The month and year could not be read from the table header.");
  process.exit(1);
}

const days = new Map();
const deferredMasses = []; // midnight Masses that belong to the following day
let current = null;
let timeCells = 0;

rows.forEach((cells, index) => {
  const where = `Row ${index + 1}`;
  const first = (cells[0] || []).map(clean).filter(Boolean);
  if (first[0] === "dátum") {
    current = null;
    return;
  }

  const dateLine = first.findIndex((line) => /^\d{1,2}\.\d{1,2}$/.test(line));
  if (dateLine >= 0) {
    const [dayNumber, dayMonth] = first[dateLine].split(".").map(Number);
    const iso = `${year}-${String(dayMonth).padStart(2, "0")}-${String(dayNumber).padStart(2, "0")}`;
    const date = new Date(`${iso}T00:00:00Z`);
    if (dayMonth !== month || Number.isNaN(date.getTime()) || date.getUTCDate() !== dayNumber) {
      problems.push(`${where}: invalid or foreign date ${first[dateLine]}.`);
      current = null;
    } else if (days.has(iso)) {
      problems.push(`${where}: duplicate day ${iso}.`);
      current = null;
    } else {
      current = {
        date: iso,
        dayName: clean(first.slice(0, dateLine).join(" ")),
        name: clean(first.slice(dateLine + 1).join(" ")),
        weekday: WEEKDAYS[date.getUTCDay()],
        masses: [],
      };
      days.set(iso, current);
    }
  } else if (first.length) {
    problems.push(`${where}: unrecognised day cell "${first.join(" ")}".`);
  }

  const timeText = clean((cells[1] || []).join(" "));
  if (!timeText) return;
  timeCells += 1;

  const time = /^(\d{1,2})[.:](\d{2})$/.exec(timeText);
  if (!time || !current) {
    problems.push(`${where}: Mass time "${timeText}" ${time ? "has no day" : "is not a time"}.`);
    return;
  }

  const intention = normalizeIntention((cells[2] || []).join(" "));
  const hour = Number(time[1]);

  if (hour === 24 && time[2] === "00") {
    // Midnight at the end of a day is the start of the next one (the website lists it there).
    const next = new Date(`${current.date}T00:00:00Z`);
    next.setUTCDate(next.getUTCDate() + 1);
    const nextIso = next.toISOString().slice(0, 10);
    deferredMasses.push({ date: nextIso, mass: { time: "00:00", intention } });
    notes.push(`${current.date} 24.00 -> ${nextIso} 00:00`);
    return;
  }
  if (hour > 23 || Number(time[2]) > 59) {
    problems.push(`${where}: invalid time ${timeText}.`);
    return;
  }

  const mass = { time: `${String(hour).padStart(2, "0")}:${time[2]}`, intention };
  if (current.masses.some((existing) => existing.time === mass.time)) problems.push(`${where}: duplicate time ${mass.time} on ${current.date}.`);
  current.masses.push(mass);
});

for (const { date, mass } of deferredMasses) {
  const target = days.get(date);
  if (!target) problems.push(`Midnight Mass belongs to ${date}, which is not in the document.`);
  else target.masses.push(mass);
}

// --- Checks ---------------------------------------------------------------------

const daysInMonth = new Date(Date.UTC(year, month, 0)).getUTCDate();
if (days.size !== daysInMonth) problems.push(`Expected ${daysInMonth} days, found ${days.size}.`);
for (let day = 1; day <= daysInMonth; day += 1) {
  const iso = `${year}-${String(month).padStart(2, "0")}-${String(day).padStart(2, "0")}`;
  if (!days.has(iso)) problems.push(`Missing day ${iso}.`);
}

let massCount = 0;
for (const day of days.values()) {
  massCount += day.masses.length;
  if (day.dayName && !day.dayName.toLowerCase().includes(day.weekday)) problems.push(`${day.date} is ${day.weekday} but the day name is "${day.dayName}".`);
}
if (massCount !== timeCells) problems.push(`Mass count ${massCount} differs from the ${timeCells} time cells in the document.`);

// --- CSV output (same format as the plugin's export) ----------------------------

function field(value, guarded) {
  let text = String(value);
  if (guarded && /^[=+\-@\t\r]/.test(text)) text = `'${text}`;
  return /[;,"\r\n\t]/.test(text) ? `"${text.replace(/"/g, '""')}"` : text;
}

function line(values, guardedIndexes) {
  return values.map((value, index) => field(value, guardedIndexes.includes(index))).join(";") + "\r\n";
}

const guarded = [1, 2, 3, 5, 7];
let csv = "\uFEFF" + line(HEADER, []);
for (const day of [...days.values()].sort((a, b) => a.date.localeCompare(b.date))) {
  const base = [day.date, day.dayName, "", day.name];
  if (day.masses.length === 0) {
    csv += line([...base, "", "", "", ""], guarded);
    continue;
  }
  for (const mass of day.masses.sort((a, b) => a.time.localeCompare(b.time))) {
    csv += line([...base, mass.time, mass.intention, "", ""], guarded);
  }
}

const outputPath = process.argv[3] || path.join(scriptDir, "..", "Databases", `db${year}-${String(month).padStart(2, "0")}.csv`);
const filled = [...days.values()].flatMap((day) => day.masses).filter((mass) => mass.intention !== "").length;

console.log(`Month: ${MONTHS[month - 1]} ${year}`);
console.log(`Days: ${days.size}, Masses: ${massCount} (time cells in document: ${timeCells})`);
console.log(`Masses with an intention: ${filled}, without: ${massCount - filled}`);
console.log(`Days without any Mass: ${[...days.values()].filter((day) => day.masses.length === 0).map((day) => day.date).join(", ") || "none"}`);
if (notes.length) console.log("Corrections:\n  " + notes.join("\n  "));

if (problems.length) {
  console.error(`\n${problems.length} problem(s):\n  ` + problems.join("\n  "));
  process.exit(1);
}

fs.mkdirSync(path.dirname(outputPath), { recursive: true });
fs.writeFileSync(outputPath, csv, "utf8");
console.log(`Written: ${outputPath}`);
