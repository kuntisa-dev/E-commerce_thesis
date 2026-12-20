import { mkdir, readFile, writeFile } from "node:fs/promises";
import { resolve } from "node:path";
import tailwind from "@tailwindcss/postcss";
import postcss from "postcss";

// Compile the Filament page using the same Tailwind installation as the storefront.
const from = resolve("../backend/resources/css/access.css");
const dir = resolve("../backend/public/build");
const to = resolve(dir, "access.css");
const { css } = await postcss([tailwind({ optimize: true })]).process(
  await readFile(from, "utf8"),
  { from, to },
);
await mkdir(dir, { recursive: true });
await writeFile(to, css);
