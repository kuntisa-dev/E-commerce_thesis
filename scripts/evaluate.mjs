// Run with scripts/test-instance evaluation. Only generated, disposable records are used.
import { createRequire } from "node:module";
import { promisify } from "node:util";
import { execFile, execFileSync } from "node:child_process";
import { writeFileSync } from "node:fs";
import assert from "node:assert/strict";
const require = createRequire(
  new URL("../frontend/package.json", import.meta.url),
);
const { chromium, expect } = require("@playwright/test");
const { DB_DATABASE: db, PGHOST, PW_CHANNEL } = process.env;
assert.match(db, /^phsar_test_[0-9a-f]{16}$/);
assert.equal(PGHOST, process.cwd() + "/.local/pg");
const run = (cmd, ...args) =>
  execFileSync(cmd, args, { encoding: "utf-8" }).trim();
const sql = (q) =>
  run("psql", "-X", "-qAt", "-v", "ON_ERROR_STOP=1", "-d", db, "-c", q);
const fixture = (change) =>
  run("php", "backend/tests/PilotFixture.php", change);
const site = "http://127.0.0.1:3000",
  api = "http://127.0.0.1:8000";
const browser = await chromium.launch({ channel: PW_CHANNEL || "chrome" });
const checks = [];
let restore;
async function signIn(name) {
  const context = await browser.newContext();
  const page = await context.newPage();
  const sockets = [];
  page.on("websocket", (ws) => {
    ws.on("framereceived", (f) => {
      if (f.payload.toString().includes("subscription_succeeded"))
        sockets.push(ws);
    });
  });
  await page.goto(site);
  await page
    .getByRole("link", { name: "Sign in", exact: true })
    .first()
    .click();
  await page.waitForURL(site + "/login");
  await page.getByRole("button", { name }).click();
  await page.waitForURL(site + "/home");
  await page.getByRole("searchbox").waitFor();
  const request = async (path, method = "GET", data) => {
    const token = (await context.cookies()).find(
      (c) => c.name === "XSRF-TOKEN",
    );
    return context.request.fetch(api + "/api/" + path, {
      method,
      data,
      headers: {
        Origin: site,
        Accept: "application/json",
        "X-XSRF-TOKEN": decodeURIComponent(token?.value || ""),
      },
    });
  };
  const visit = async (path) => {
    const panel = await context.newPage();
    try {
      const response = await panel.goto(api + path);
      return {
        status: () => response.status(),
        text: await panel.locator("body").innerText(),
      };
    } finally {
      await panel.close();
    }
  };
  return { request, visit, page, sockets };
}

async function check(role, action, expected, result, evidence) {
  const response = await result;
  const status = response.status();
  const detail =
    typeof evidence === "function" ? await evidence(response) : evidence;
  const ok = status === expected && detail.ok !== false;
  checks.push({
    role,
    action,
    expected,
    status,
    ok,
    evidence: detail.label || detail,
  });
  console.log(role, action, expected, status, ok ? "PASS" : "FAIL");
  return response;
}
function pageHas(text) {
  return (r) => ({
    label: "Visible text includes “" + text + "”",
    ok: r.text.includes(text),
  });
}
function saved(query, expected, label) {
  return () => {
    const value = sql(query);
    return { label: label + " " + value, ok: value === expected };
  };
}
function report() {
  const rate = (n, total) =>
    total
      ? n + "/" + total + " (" + ((100 * n) / total).toFixed(1) + "%)"
      : "No data";
  const lines = [
    "# Phsar Norton RBAC evaluation",
    "",
    "Captured " +
      new Date().toISOString().slice(0, 10) +
      " UTC. Run `./scripts/test-instance evaluation` after building to reproduce on an isolated PostgreSQL database. The latest run writes `.local/evaluation.md`.",
    "",
    "Four fictional accounts sign in through the website. Browser checks open the management pages. API checks use the same sessions. A Laravel fixture assigns roles and moves one two-week assignment past its end time. Selected writes are checked against PostgreSQL. All results apply only to these cases.",
    "",
    "## Observed errors",
    "",
    "| Role during check | False grants / expected denials | False denials / expected allows |",
    "|---|---:|---:|",
  ];
  for (const name of [...new Set(checks.map((c) => c.role)), "All cases"]) {
    const subset = checks.filter(
      (c) => name === "All cases" || c.role === name,
    );
    const deny = subset.filter((c) => c.expected >= 400),
      allow = subset.filter((c) => c.expected < 400);
    lines.push(
      "| " +
        name +
        " | " +
        rate(deny.filter((c) => c.status < 400).length, deny.length) +
        " | " +
        rate(allow.filter((c) => c.status >= 400).length, allow.length) +
        " |",
    );
  }
  lines.push(
    "",
    "## Expected and actual outcomes",
    "",
    "| Role | Action | Expected HTTP | Actual HTTP | Evidence | Result |",
    "|---|---|---:|---:|---|---|",
  );
  checks.forEach((c) =>
    lines.push(
      [
        "",
        c.role,
        c.action,
        c.expected,
        c.status,
        c.evidence,
        c.ok ? "Pass" : "Fail",
        "",
      ]
        .join(" | ")
        .trim(),
    ),
  );
  lines.push(
    "",
    "The rates use the HTTP access decision. An unexpected status, page content or stored result also fails the run. An empty denominator appears as “No data”.",
    "",
    "## Recovery check",
    "",
    restore || "Not reached.",
    "",
  );
  writeFileSync(".local/evaluation.md", lines.join("\n"));
}
try {
  const [student, staff, lecturer, admin] = await Promise.all(
    ["Student", "Staff", "Lecturer", "Administrator"].map(signIn),
  );
  for (const [name, member] of [
    ["student", student],
    ["lecturer", lecturer],
    ["staff", staff],
  ]) {
    await check(
      "Member",
      "Browse as " + name,
      200,
      member.request("listings"),
      async (r) => ({
        label: "12 listings",
        ok: (await r.json()).length === 12,
      }),
    );
    await check(
      "Member",
      "Open management as " + name,
      403,
      member.visit("/admin"),
      pageHas("Access denied"),
    );
    await check(
      "Member",
      "Read management session as " + name,
      403,
      member.request("management/session"),
      "Direct API request",
    );
  }
  const [book] = await (await student.request("listings?q=Python")).json();
  const [laptop] = await (await student.request("listings?q=laptop")).json();
  assert.ok(Number.isInteger(book.id) && Number.isInteger(laptop.id));
  const submitted = await student.request("reports", "POST", {
    target_type: "listing",
    target_id: book.id,
    reason: "Pilot report on textbook",
  });
  assert.equal(submitted.status(), 201);
  const chat = await (
    await student.request("listings/" + laptop.id + "/conversations", "POST", {
      body: "Is pickup available?",
    })
  ).json();
  const request = await (
    await student.request("listings/" + book.id + "/requests", "POST")
  ).json();
  assert.ok(Number.isInteger(request.id));
  const state = (expected) =>
    saved(
      "SELECT status FROM donation_requests WHERE id=" + request.id,
      expected,
      "Request state",
    );
  const decide = (member, action, more = {}) =>
    member.request("requests/" + request.id, "PATCH", { action, ...more });
  await check(
    "Member",
    "Read own conversation",
    200,
    student.request("conversations/" + chat.id + "/messages"),
    "Participant session",
  );
  await check(
    "Administrator",
    "Read another pair’s conversation",
    403,
    admin.request("conversations/" + chat.id + "/messages"),
    "Nonparticipant session",
  );
  await check(
    "Administrator",
    "Edit another seller’s price",
    403,
    admin.request("listings/" + laptop.id, "PATCH", { price: 5 }),
    saved(
      "SELECT price FROM listings WHERE id=" + laptop.id,
      "450.00",
      "Stored USD",
    ),
  );
  await check(
    "Administrator",
    "Read audit history",
    200,
    admin.visit("/admin/audit-history"),
    "Browser page",
  );
  await check(
    "Administrator",
    "Approve another donor’s request",
    403,
    decide(admin, "approve"),
    state("pending"),
  );
  await check(
    "Member",
    "Approve own request as requester",
    403,
    decide(student, "approve"),
    state("pending"),
  );
  const grants = await admin.page.context().newPage();
  await grants.goto(api + "/admin/users");
  await grants.getByRole("button", { name: "View Sopheak Lim" }).click();
  await grants.getByRole("link", { name: "Manage Roles" }).click();
  await grants.getByRole("checkbox", { name: "Report Reviewer" }).check();
  const ends = new Date(Date.now() + 14 * 86400000 + 7 * 3600000)
    .toISOString()
    .slice(0, 16);
  await grants.getByLabel(/Expiration date and time/).fill(ends);
  await grants
    .getByLabel("Reason for change")
    .fill("Two weeks of report coverage");
  await grants.getByRole("button", { name: "Review Changes" }).click();
  await expect(
    grants.getByRole("dialog", { name: "Review Changes" }),
  ).toContainText("Read reports");
  const saving = grants.waitForResponse(
    (r) => r.url().includes("/update") && r.request().method() === "POST",
  );
  await grants.getByRole("button", { name: "Save changes" }).click();
  await check(
    "Administrator",
    "Preview and save temporary review duty",
    200,
    saving,
    saved(
      "SELECT count(*) FROM user_roles JOIN roles ON roles.id = role_id WHERE name='Report Reviewer' AND ends_at BETWEEN starts_at + interval '13 days 23 hours' AND starts_at + interval '14 days 1 hour'",
      "1",
      "Two-week assignments",
    ),
  );
  await grants.close();
  await check(
    "Report Reviewer",
    "Inspect submitted report",
    200,
    lecturer.visit("/admin/cases"),
    pageHas("Pilot report on textbook"),
  );
  await check(
    "Report Reviewer",
    "Open account controls",
    403,
    lecturer.visit("/admin/users"),
    "Direct link",
  );
  fixture("expire");
  await check(
    "Member",
    "Read reports after reviewer expiry",
    403,
    lecturer.visit("/admin/cases"),
    "Existing lecturer session",
  );
  await check(
    "Member",
    "Browse after reviewer expiry",
    200,
    lecturer.request("listings"),
    "Same session",
  );
  fixture("reviewer");
  fixture("moderator");
  await check(
    "Reviewer and Moderator",
    "Inspect with two grants",
    200,
    lecturer.visit("/admin/cases"),
    pageHas("Pilot report on textbook"),
  );
  await check(
    "Reviewer and Moderator",
    "Open role settings",
    403,
    lecturer.visit("/admin/roles"),
    "Direct link",
  );
  fixture("remove-reviewer");
  await check(
    "Moderator",
    "Inspect after removing one grant",
    200,
    lecturer.visit("/admin/cases"),
    pageHas("Pilot report on textbook"),
  );
  await check(
    "Moderator",
    "Open account controls",
    403,
    lecturer.visit("/admin/users"),
    "Direct link",
  );
  await check(
    "Moderator",
    "Approve another donor’s request",
    403,
    decide(lecturer, "approve"),
    state("pending"),
  );
  fixture("remove-moderator");
  await check(
    "Member",
    "Inspect after removing both grants",
    403,
    lecturer.visit("/admin/cases"),
    "Same lecturer session",
  );
  await check(
    "Member",
    "Donor approves one copy",
    200,
    decide(staff, "approve"),
    state("approved"),
  );
  restore = run("./scripts/restore-check", "--test");
  fixture("locations");
  await check(
    "Location Manager",
    "Manage rooms",
    200,
    lecturer.visit("/admin/settings"),
    "Browser page",
  );
  await check(
    "Location Manager",
    "Confirm another donor’s pickup",
    403,
    decide(lecturer, "collect"),
    state("approved"),
  );
  fixture("close-room");
  assert.equal(state("paused")().ok, true);
  const proposed = await check(
    "Member",
    "Donor proposes another room",
    200,
    decide(staff, "propose", {
      location: "Library",
      collection_times: "Weekday morning",
      deadline_at: new Date(Date.now() + 86400000).toISOString(),
    }),
    state("paused"),
  );
  await check(
    "Member",
    "Recipient accepts new room",
    200,
    decide(student, "accept", { proposal: (await proposed.json()).proposal }),
    saved(
      "SELECT location FROM donation_requests WHERE id=" + request.id,
      "Library",
      "Stored location",
    ),
  );
  await check(
    "Member",
    "Donor confirms collection",
    200,
    decide(staff, "collect"),
    state("collected"),
  );
  // The DCS Room is closed. Use the original donation with an open room for the deadline test.
  fixture("reopen-room");
  fixture("race-setup");
  await Promise.all(
    ["race-collect", "race-expire"].map((op) =>
      promisify(execFile)("php", ["backend/tests/PilotFixture.php", op]),
    ),
  );
  assert.equal(
    sql("SELECT status FROM donation_requests ORDER BY id DESC LIMIT 1"),
    "expired",
  );
  assert.equal(
    sql(
      "SELECT count(*) FROM donation_request_events WHERE donation_request_id=(SELECT max(id) FROM donation_requests) AND to_status IN ('expired','collected')",
    ),
    "1",
  );
  console.log(
    "At deadline, concurrent collection and expiry produced exactly one terminal event.",
  );
  fixture("depart");
  await check(
    "Former operator",
    "Browse after departure",
    401,
    lecturer.request("listings"),
    "Session removed",
  );
  fixture("verify");
  const verified = await signIn("Lecturer");
  await check(
    "Member",
    "Browse after re-verification",
    200,
    verified.request("listings"),
    "Fresh sign-in",
  );
  await check(
    "Member",
    "Open rooms after re-verification",
    403,
    verified.visit("/admin/settings"),
    "No elevated role restored",
  );
  await expect.poll(() => student.sockets.length).toBeGreaterThan(0);
  const socket = student.sockets.at(-1);
  assert.ok(!socket.isClosed());
  fixture("suspend");
  await expect.poll(() => socket.isClosed()).toBe(true);
  await check(
    "Suspended",
    "Read private messages",
    401,
    student.request("conversations"),
    "Session removed and WebSocket disconnected",
  );
  await student.page.waitForURL(site + "/login", { timeout: 35000 });
  await check(
    "Suspended",
    "Sign in again",
    403,
    student.request("demo-login", "POST", { role: "student" }),
    "No replacement session",
  );
  assert.ok(
    checks.every((r) => r.ok),
    "Check .local/evaluation.md for failures",
  );
} finally {
  await browser.close();
  report();
}
