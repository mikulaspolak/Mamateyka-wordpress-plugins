// Converts the yearly Mass-intentions workbook (12 sheets "01".."12") into the plugin's CSV format.
// Usage: node excel-to-csv.mjs "<path to xlsx>" ["<output csv>"]
// No npm dependencies: it only needs Node's built-in modules.

import fs from "node:fs";
import path from "node:path";
import zlib from "node:zlib";
import { fileURLToPath } from "node:url";

const scriptDir = path.dirname(fileURLToPath(import.meta.url));
const inputPath = process.argv[2];
const outputPath = process.argv[3] || path.join(scriptDir, "..", "Databases", "db2027.csv");

if (!inputPath) {
  console.error('Usage: node excel-to-csv.mjs "<path to xlsx>" ["<output csv>"]');
  process.exit(2);
}

const MONTHS = ["január", "február", "marec", "apríl", "máj", "jún", "júl", "august", "september", "október", "november", "december"];
const WEEKDAYS = ["nedeľa", "pondelok", "utorok", "streda", "štvrtok", "piatok", "sobota"]; // Date#getUTCDay() order
const TYPES = new Set(["slávnosť", "sviatok", "spomienka", "vlastné slávenie"]);
const HEADER = ["datum", "typ_slavenia", "nazov_slavenia", "cas", "umysel", "milodar", "knaz"];
// "vlastné slávenie" is still recognised in the workbook, but it is no longer an allowed type: such days become ordinary days
// and keep their celebration name (Veľký piatok, Biela sobota, Všetci zosnulí).
const OUTPUT_TYPES = new Set(["slávnosť", "sviatok", "spomienka"]);

const problems = [];
const notes = [];

// --- Minimal ZIP + XML reading ------------------------------------------------

function openZip(buffer) {
  const eocd = buffer.lastIndexOf(Buffer.from([0x50, 0x4b, 0x05, 0x06]));
  if (eocd < 0) throw new Error("Not a ZIP/XLSX file.");
  const count = buffer.readUInt16LE(eocd + 10);
  let pointer = buffer.readUInt32LE(eocd + 16);
  const entries = new Map();

  for (let i = 0; i < count; i += 1) {
    if (buffer.readUInt32LE(pointer) !== 0x02014b50) throw new Error("Corrupt ZIP directory.");
    const method = buffer.readUInt16LE(pointer + 10);
    const compressedSize = buffer.readUInt32LE(pointer + 20);
    const nameLength = buffer.readUInt16LE(pointer + 28);
    const extraLength = buffer.readUInt16LE(pointer + 30);
    const commentLength = buffer.readUInt16LE(pointer + 32);
    const localOffset = buffer.readUInt32LE(pointer + 42);
    const name = buffer.toString("utf8", pointer + 46, pointer + 46 + nameLength);
    entries.set(name, { method, compressedSize, localOffset });
    pointer += 46 + nameLength + extraLength + commentLength;
  }

  return (name) => {
    const entry = entries.get(name);
    if (!entry) throw new Error(`Missing entry in workbook: ${name}`);
    const nameLength = buffer.readUInt16LE(entry.localOffset + 26);
    const extraLength = buffer.readUInt16LE(entry.localOffset + 28);
    const start = entry.localOffset + 30 + nameLength + extraLength;
    const data = buffer.subarray(start, start + entry.compressedSize);
    return (entry.method === 0 ? data : zlib.inflateRawSync(data)).toString("utf8");
  };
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

function textRuns(xml) {
  let text = "";
  for (const match of xml.matchAll(/<t(?:\s[^>]*)?>([\s\S]*?)<\/t>/g)) text += decodeEntities(match[1]);
  return text;
}

function attribute(attributes, name) {
  const match = new RegExp(`\\b${name}="([^"]*)"`).exec(attributes);
  return match ? decodeEntities(match[1]) : null;
}

function readSharedStrings(read) {
  const xml = read("xl/sharedStrings.xml");
  return [...xml.matchAll(/<si>([\s\S]*?)<\/si>/g)].map((match) => textRuns(match[1].replace(/<rPh\b[\s\S]*?<\/rPh>/g, "")));
}

function readSheetList(read) {
  const workbook = read("xl/workbook.xml");
  const relationships = read("xl/_rels/workbook.xml.rels");
  const targets = new Map();
  for (const match of relationships.matchAll(/<Relationship\b([^>]*)\/?>/g)) {
    targets.set(attribute(match[1], "Id"), attribute(match[1], "Target"));
  }

  const sheets = [];
  for (const match of workbook.matchAll(/<sheet\b([^>]*)\/?>/g)) {
    const target = targets.get(attribute(match[1], "r:id"));
    sheets.push({ name: attribute(match[1], "name"), file: "xl/" + target.replace(/^\/?(xl\/)?/, "") });
  }
  return sheets;
}

// Returns rows as { row: number, cells: { A: {text, number}, ... } }.
function readSheet(xml, shared) {
  const rows = [];
  for (const rowMatch of xml.matchAll(/<row\b([^>]*)>([\s\S]*?)<\/row>/g)) {
    const cells = {};
    for (const cellMatch of rowMatch[2].matchAll(/<c\b([^>]*?)(?:\/>|>([\s\S]*?)<\/c>)/g)) {
      const address = attribute(cellMatch[1], "r");
      const type = attribute(cellMatch[1], "t");
      const body = cellMatch[2] || "";
      const valueMatch = /<v>([\s\S]*?)<\/v>/.exec(body);
      let text = null;
      let number = null;

      if (type === "s" && valueMatch) text = shared[Number(valueMatch[1])];
      else if (type === "inlineStr") text = textRuns(body);
      else if (type === "str" && valueMatch) text = decodeEntities(valueMatch[1]);
      else if (valueMatch && (type === null || type === "n")) number = Number(valueMatch[1]);

      if (text === null && number === null) continue;
      cells[address.replace(/\d+/g, "")] = { text, number };
    }
    rows.push({ row: Number(attribute(rowMatch[1], "r")), cells });
  }
  return rows;
}

// --- Workbook interpretation -----------------------------------------------------

const clean = (value) => value.replace(/\s+/g, " ").trim();
const fold = (value) => value.normalize("NFD").replace(/[\u0300-\u036f]/g, "").toLowerCase();

function parseDayCell(text) {
  const lines = text.split(/\r?\n/).map((line) => line.trim()).filter(Boolean);
  const dateIndex = lines.findIndex((line) => /^\d{1,2}\.\d{1,2}$/.test(line));
  if (dateIndex < 0) return null;

  const before = lines.slice(0, dateIndex);
  let type = "";
  if (before.length > 1 && TYPES.has(before[before.length - 1])) type = before.pop();

  return {
    dayMonth: lines[dateIndex].split(".").map(Number),
    dayName: clean(before.join(" ")),
    type,
    name: clean(lines.slice(dateIndex + 1).join(" ")),
  };
}

function timeFromFraction(value) {
  const minutes = Math.round(value * 1440);
  return `${String(Math.floor(minutes / 60)).padStart(2, "0")}:${String(minutes % 60).padStart(2, "0")}`;
}

function donationText(value) {
  return Number.isInteger(value) ? String(value) : value.toFixed(2);
}

const read = openZip(fs.readFileSync(inputPath));
const shared = readSharedStrings(read);
const sheets = readSheetList(read);
if (sheets.length !== 12) problems.push(`Expected 12 sheets, found ${sheets.length}.`);

const days = new Map();
let massCells = 0;
let year = null;

sheets.forEach((sheet, index) => {
  const month = index + 1;
  const rows = readSheet(read(sheet.file), shared);
  let current = null;
  let titleSeen = false;

  for (const { row, cells } of rows) {
    const where = `Sheet ${sheet.name}, row ${row}`;
    const title = cells.C?.text && /na mesiac (\S+) (\d{4})/.exec(cells.C.text);
    if (title) {
      titleSeen = true;
      if (fold(title[1]) !== fold(MONTHS[index])) problems.push(`${where}: header says "${title[1]}" but the sheet is month ${month}.`);
      if (year === null) year = Number(title[2]);
      else if (year !== Number(title[2])) problems.push(`${where}: year ${title[2]} differs from ${year}.`);
    }

    const label = cells.A?.text;
    if (label !== undefined && label !== null) {
      if (/^RKC\b/.test(label.trim()) || label.trim() === "dátum") {
        current = null;
      } else if (label.trim() !== "") {
        const parsed = parseDayCell(label);
        if (!parsed) {
          problems.push(`${where}: unrecognised day cell "${clean(label)}".`);
          current = null;
        } else if (parsed.dayMonth[1] !== month) {
          problems.push(`${where}: date ${parsed.dayMonth.join(".")} does not belong to month ${month}.`);
          current = null;
        } else {
          const iso = `${year}-${String(month).padStart(2, "0")}-${String(parsed.dayMonth[0]).padStart(2, "0")}`;
          const parsedDate = new Date(`${iso}T00:00:00Z`);
          if (Number.isNaN(parsedDate.getTime()) || parsedDate.getUTCDate() !== parsed.dayMonth[0]) {
            problems.push(`${where}: invalid date ${iso}.`);
            current = null;
          } else if (days.has(iso)) {
            problems.push(`${where}: duplicate day ${iso}.`);
            current = null;
          } else {
            if (parsed.type && !OUTPUT_TYPES.has(parsed.type)) {
              notes.push(`${iso}: type "${parsed.type}" -> ordinary day (name kept: "${parsed.name}")`);
            }
            current = {
              date: iso,
              dayName: parsed.dayName, // only used to cross-check the weekday; it is not stored
              type: OUTPUT_TYPES.has(parsed.type) ? parsed.type : "",
              name: parsed.name,
              masses: [],
              weekday: WEEKDAYS[parsedDate.getUTCDay()],
            };
            days.set(iso, current);
          }
        }
      }
    }

    if (cells.B?.number !== undefined && cells.B.number !== null) {
      massCells += 1;
      if (!current) {
        problems.push(`${where}: Mass time without a day.`);
        continue;
      }
      const time = timeFromFraction(cells.B.number);
      if (current.masses.some((mass) => mass.time === time)) {
        problems.push(`${where}: duplicate time ${time} on ${current.date}.`);
        continue;
      }
      current.masses.push({
        time,
        intention: clean(cells.C?.text ?? ""),
        donation: typeof cells.D?.number === "number" ? donationText(cells.D.number) : clean(cells.D?.text ?? ""),
        priest: clean(cells.E?.text ?? ""),
      });
    }
  }

  if (!titleSeen) problems.push(`Sheet ${sheet.name}: month header not found.`);
});

if (year === null) {
  problems.push("The year could not be read from the sheet headers.");
} else {
  const expectedDays = (year % 4 === 0 && year % 100 !== 0) || year % 400 === 0 ? 366 : 365;
  if (days.size !== expectedDays) problems.push(`Expected ${expectedDays} days, found ${days.size}.`);

  const cursor = new Date(`${year}-01-01T00:00:00Z`);
  while (cursor.getUTCFullYear() === year) {
    const iso = cursor.toISOString().slice(0, 10);
    if (!days.has(iso)) problems.push(`Missing day ${iso}.`);
    cursor.setUTCDate(cursor.getUTCDate() + 1);
  }
}

let massCount = 0;
for (const day of days.values()) {
  massCount += day.masses.length;
  if (day.dayName && !day.dayName.toLowerCase().includes(day.weekday)) {
    problems.push(`${day.date} is ${day.weekday} but the day name is "${day.dayName}".`);
  }
}
if (massCount !== massCells) problems.push(`Mass count ${massCount} differs from the ${massCells} time cells in the workbook.`);

// --- CSV output (same format as the plugin's export) ----------------------------

function field(value, guarded) {
  let text = String(value);
  if (guarded && /^[=+\-@\t\r]/.test(text)) text = `'${text}`;
  return /[;,"\r\n\t]/.test(text) ? `"${text.replace(/"/g, '""')}"` : text;
}

function line(values, guardedIndexes) {
  return values.map((value, index) => field(value, guardedIndexes.includes(index))).join(";") + "\r\n";
}

const guarded = [1, 2, 4, 6];
let csv = "\uFEFF" + line(HEADER, []);
for (const day of [...days.values()].sort((a, b) => a.date.localeCompare(b.date))) {
  const base = [day.date, day.type, day.name];
  if (day.masses.length === 0) {
    csv += line([...base, "", "", "", ""], guarded);
    continue;
  }
  for (const mass of day.masses.sort((a, b) => a.time.localeCompare(b.time))) {
    csv += line([...base, mass.time, mass.intention, mass.donation, mass.priest], guarded);
  }
}

const typeCounts = {};
for (const day of days.values()) typeCounts[day.type || "(none)"] = (typeCounts[day.type || "(none)"] || 0) + 1;
const filled = [...days.values()].flatMap((day) => day.masses).filter((mass) => mass.intention !== "").length;

console.log(`Year: ${year}`);
console.log(`Days: ${days.size}, Masses: ${massCount} (time cells in workbook: ${massCells})`);
console.log(`Masses with an intention: ${filled}, without: ${massCount - filled}`);
console.log("Celebration types:", JSON.stringify(typeCounts));
if (notes.length) console.log("Changes:\n  " + notes.join("\n  "));

if (problems.length) {
  console.error(`\n${problems.length} problem(s):\n  ` + problems.join("\n  "));
  process.exit(1);
}

fs.mkdirSync(path.dirname(outputPath), { recursive: true });
fs.writeFileSync(outputPath, csv, "utf8");
console.log(`Written: ${outputPath}`);
