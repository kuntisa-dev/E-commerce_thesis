// Run through ./scripts/load-check. No external target or configurable request count.
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";

const { DB_DATABASE: db, LARAVEL_STORAGE_PATH: storage } = process.env;
assert.match(db, /^phsar_load_[a-f0-9]{16}$/);
assert.equal(storage, process.cwd() + "/.local/" + db + "/backend/storage");
const students = JSON.parse(readFileSync(storage + "/students.json", "utf8"));
assert.equal(new Set(students.map(({ id }) => id)).size, 175);

async function request(student, path, method = "GET") {
  const start = performance.now();
  const response = await fetch("http://127.0.0.1:18763/api/" + path, {
    method,
    headers: {
      Accept: "application/json",
      Origin: "http://127.0.0.1:3000",
      Cookie: student.cookie,
      "X-CSRF-TOKEN": student.csrf,
    },
    redirect: "error",
    signal: AbortSignal.timeout(15000),
  });
  const body = await response.arrayBuffer();
  const ms = performance.now() - start;
  assert.equal(
    response.status,
    method === "GET" ? 200 : 204,
    path + " HTTP " + response.status,
  );
  if (response.headers.has("X-Has-More")) {
    assert.match(
      response.headers.get("Access-Control-Expose-Headers") ?? "",
      /X-Has-More/i,
    );
  }
  if (path.startsWith("photos/")) {
    assert.match(response.headers.get("content-type") ?? "", /^image\/webp/);
    assert.match(response.headers.get("cache-control") ?? "", /no-store/);
    return { ms, bytes: body.byteLength, data: Buffer.from(body) };
  }
  return {
    ms,
    bytes: body.byteLength,
    data: body.byteLength ? JSON.parse(Buffer.from(body)) : null,
    more: response.headers.get("X-Has-More"),
  };
}

function page({ data, more }, rows = 24, hasMore = "1") {
  assert.ok(Array.isArray(data));
  assert.equal(data.length, rows);
  assert.equal(more, hasMore);
  return data;
}

function workload(student, index) {
  const reads = [
    [
      "session",
      "session",
      ({ data }) => assert.equal(data.user.id, student.id),
    ],
    ["browse", "listings", page],
    [
      "options",
      "options",
      ({ data }) => {
        assert.ok(data.majors.includes("Computer Science"));
        assert.deepEqual(data.study_years, [1, 2, 3, 4]);
      },
    ],
    ["next", "listings?page=2", page],
    ["major", "listings?sort=major", page],
    [
      "for-you",
      "listings?sort=for_you",
      (r) =>
        assert.ok(
          page(r).every(
            (item) =>
              item.owner.id !== student.id && item.status === "available",
          ),
        ),
    ],
    [
      "study-area",
      "listings?study_area=Architecture",
      (r) =>
        assert.ok(
          page(r).every((item) => item.study_areas.includes("Architecture")),
        ),
    ],
    [
      "search",
      "listings?q=CS",
      (r) => {
        assert.ok(
          page(r).every((item) => item.owner.major === "Computer Science"),
        );
      },
    ],
    [
      "notifications",
      "notifications",
      (r) => {
        assert.ok(
          page(r).every((notice) => notice.conversation_id === student.chat),
        );
      },
    ],
    [
      "inbox",
      "conversations",
      (r) => {
        assert.equal(page(r, 1, "0")[0].id, student.chat);
      },
    ],
    [
      "messages",
      `conversations/${student.chat}/messages`,
      (r) => {
        assert.ok(
          page(r, 30, "0").every((m) =>
            m.body.startsWith(`Chat ${student.chat} `),
          ),
        );
      },
    ],
  ];
  // Rotate the starting point so different routes run concurrently. Each
  // student saves the same popular listing and checks their own saved view.
  const start = index % reads.length;
  const steps = [...reads.slice(start), ...reads.slice(0, start)];
  steps.splice(
    index % (reads.length + 1),
    0,
    [
      "favorite",
      `listings/${student.listing}/favorite`,
      (r) => assert.equal(r.bytes, 0),
      "POST",
    ],
    [
      "saved",
      "listings?scope=saved",
      (r) => {
        const [item] = page(r, 1, "0");
        assert.equal(item.id, student.listing);
        assert.equal(item.saved, true);
      },
    ],
  );
  return steps;
}

function latency(samples) {
  const times = samples.map((s) => s.ms).sort((a, b) => a - b);
  const percentile = (p) => times[Math.ceil(times.length * p) - 1].toFixed(1);
  return `p50=${percentile(0.5)}ms p95=${percentile(0.95)}ms`;
}

async function measure(group) {
  const samples = [];
  const errors = [];
  const start = performance.now();
  await Promise.all(
    group.map(async (student, index) => {
      for (const [label, path, check, method] of workload(student, index)) {
        const sent = performance.now();
        try {
          const result = await request(student, path, method);
          check(result);
          samples.push({ label, ms: result.ms });
        } catch (error) {
          samples.push({ label, ms: performance.now() - sent });
          errors.push(
            `${label} for student ${student.id} failed with ${error.message}`,
          );
        }
      }
    }),
  );
  const seconds = (performance.now() - start) / 1000;
  const rate = (samples.length / seconds).toFixed(1);
  console.log(
    `students=${group.length} requests=${samples.length} errors=${errors.length} ${latency(samples)} ${rate} req/s in ${seconds.toFixed(2)}s`,
  );
  for (const label of [...new Set(samples.map((s) => s.label))].sort()) {
    console.log(
      "  " + label.padEnd(14),
      latency(samples.filter((s) => s.label === label)),
    );
  }
  if (errors.length) {
    console.error(errors.slice(0, 5).join("\n"));
    process.exitCode = 1;
  }
}

const baseline = process.argv[2] === "--baseline";
const first = students[0];
assert.equal((await request(first, "session")).data.user.id, first.id);
// Fail before any concurrency if the current catalog is still unbounded.
for (let i = 0; i < 3; i++) {
  const result = await request(first, "listings");
  const { ms, bytes, data, more } = result;
  console.log(
    `GET /api/listings rows=${data.length} bytes=${bytes} time=${ms.toFixed(1)}ms has-more=${more}`,
  );
  if (baseline) assert.equal(data.length, 10012);
  else page(result);
}
if (!baseline) {
  await measure(students.slice(0, 25));
  if (!process.exitCode) await measure(students.slice(25, 75));
  if (!process.exitCode) await measure(students.slice(75, 175));
  if (!process.exitCode) {
    // A separate burst of real, private cover downloads, outside the JSON timings.
    const { data } = await request(first, "listings/" + first.listing);
    const path = new URL(data.photos[0]).pathname.replace(/^\/api\//, "");
    assert.match(path, /^photos\/\d+$/);
    const original = readFileSync("demo-media/laptop.webp");
    const photos = await Promise.all(
      students.slice(75, 175).map(async (student) => {
        const response = await request(student, path);
        assert.ok(response.data.equals(original));
        return response;
      }),
    );
    console.log(
      `private photos=${photos.length} bytes_each=${original.byteLength} ${latency(photos)}`,
    );
  }
}
