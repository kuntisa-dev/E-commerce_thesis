import { test, expect, type APIRequest, type Page } from "@playwright/test";

const backend = "http://127.0.0.1:8000";
const site = "http://127.0.0.1:3000";
async function member(api: APIRequest, role: string) {
  const client = await api.newContext({
    baseURL: backend,
    extraHTTPHeaders: { Origin: site, Accept: "application/json" },
  });
  async function call(url: string, method = "GET", data?: object) {
    const token = (await client.storageState()).cookies.find(
      (c) => c.name === "XSRF-TOKEN",
    );
    return client.fetch("/api/" + url, {
      method,
      data,
      headers: { "X-XSRF-TOKEN": decodeURIComponent(token!.value) },
    });
  }
  await client.get("/sanctum/csrf-cookie");
  const signedIn = await call("demo-login", "POST", { role });
  expect(signedIn.status()).toBe(200);
  return { client, call };
}
test("two approvals from separate donor sessions cannot reserve the same final copy", async ({
  playwright,
}) => {
  const [a, b, x, y] = await Promise.all(
    ["staff", "staff", "student", "lecturer"].map((role) =>
      member(playwright.request, role),
    ),
  );
  const post = await a.call("listings", "POST", {
    title: "Single copy " + Date.now(),
    description: "A copy for one reader.",
    location: "Library",
    category: "Books",
    condition: "Good",
    type: "donation",
    quantity: 1,
    collection_times: "Friday at noon",
    instructions: "At the entrance.",
  });
  expect(post.status()).toBe(201);
  const { id } = await post.json();
  const path = "listings/" + id;
  try {
    const requests = await Promise.all(
      [x, y].map(async (user) =>
        (await user.call(path + "/requests", "POST")).json(),
      ),
    );
    expect(requests.map((r) => r.status)).toEqual(["pending", "pending"]);
    const results = await Promise.all(
      [a, b].map((donor, n) =>
        donor.call("requests/" + requests[n].id, "PATCH", {
          action: "approve",
        }),
      ),
    );
    expect(results.map((r) => r.status()).sort()).toEqual([200, 422]);
    const approved = results.findIndex((r) => r.status() === 200);
    const { status, available_quantity } = await (await a.call(path)).json();
    expect([status, available_quantity]).toEqual(["reserved", 0]);
    const release = await [x, y][approved].call(
      "requests/" + requests[approved].id,
      "PATCH",
      { action: "cancel" },
    );
    expect(release.status()).toBe(200);
    expect(await (await a.call(path)).json()).toMatchObject({
      status: "available",
      available_quantity: 1,
    });
    const pending = "requests/" + requests[1 - approved].id;
    expect(
      (await a.call(pending, "PATCH", { action: "approve" })).status(),
    ).toBe(200);
    expect(
      (await a.call(pending, "PATCH", { action: "collect" })).status(),
    ).toBe(200);
    expect(await (await a.call(path)).json()).toMatchObject({
      status: "completed",
      available_quantity: 0,
    });
  } finally {
    const item = await (await a.call(path)).json();
    if (item.status !== "completed") await a.call(path, "DELETE");
    await Promise.all([a, b, x, y].map((account) => account.client.dispose()));
  }
});

async function signIn(page: Page, name: string) {
  await page.goto("/");
  await page.getByRole("link", { name: "Sign in", exact: true }).click();
  await expect(page).toHaveURL("/login");
  await page.getByRole("button", { name }).click();
  await expect(page).toHaveURL("/home");
  await expect(page.getByRole("searchbox")).toBeVisible();
}
test("new messages reach the recipient through a private Reverb subscription", async ({
  page,
  playwright,
}) => {
  const frames: string[] = [];
  page.on("websocket", (ws) =>
    ws.on("framereceived", (frame) => frames.push(frame.payload.toString())),
  );
  await signIn(page, "Lecturer");
  await expect
    .poll(() =>
      frames.some(
        (f) =>
          f.includes("subscription_succeeded") &&
          f.includes("private-members."),
      ),
    )
    .toBe(true);
  const student = await member(playwright.request, "student");
  try {
    const [laptop] = await (await student.call("listings?q=laptop")).json();
    expect(
      (
        await student.call("listings/" + laptop.id + "/conversations", "POST", {
          body: "Is pickup at Room G_102 still convenient?",
        })
      ).status(),
    ).toBe(200);
    await expect
      .poll(() =>
        frames.some(
          (f) => f.includes('"activity"') && f.includes("private-members."),
        ),
      )
      .toBe(true);
    expect(frames.every((f) => !f.includes("Room G_102"))).toBe(true);
    await page.getByRole("button", { name: /notifications,/i }).click();
    await expect(
      page
        .getByRole("dialog")
        .getByText(/sent a message about.*laptop/i)
        .first(),
    ).toBeVisible();
  } finally {
    await student.client.dispose();
  }
});
test("management requires a grant and an administrator can find a member", async ({
  page,
  playwright,
}) => {
  const student = await member(playwright.request, "student");
  try {
    expect((await student.client.get("/admin")).status()).toBe(403);
  } finally {
    await student.client.dispose();
  }
  await signIn(page, "Administrator");
  await page.getByRole("button", { name: "Account menu" }).click();
  const opened = page.context().waitForEvent("page");
  await page.getByText("Management System", { exact: true }).click();
  const management = await opened;
  await expect(management).toHaveURL(backend + "/admin");
  await expect(
    management.getByRole("heading", { name: "Management System" }),
  ).toBeVisible();
  await management
    .getByRole("link", { name: "Users", exact: true })
    .first()
    .click();
  await expect(
    management.getByRole("button", { name: "View Dara Sok" }),
  ).toBeVisible();
});
test("sale edits persist and a sold listing leaves active search results", async ({
  page,
}) => {
  await signIn(page, "Lecturer");
  await page.getByRole("button", { name: "Post item" }).click();
  const modal = page.getByRole("dialog");
  const title = "Practice sale " + Date.now();
  await modal.getByLabel("Title", { exact: true }).fill(title);
  const areas = modal.getByRole("group", { name: "Study areas" });
  await areas
    .getByRole("button", { name: "Edit areas" })
    .click({ timeout: 4000 });
  await areas.getByRole("checkbox", { name: "Law" }).check();
  await areas.getByRole("checkbox", { name: "Business" }).check();
  await modal.getByLabel("Course year").selectOption("3");
  await modal.getByRole("combobox", { name: "Category" }).selectOption("Books");
  await modal.getByRole("combobox", { name: "Condition" }).selectOption("New");
  await modal.getByLabel("Description").fill("Boxed set of workbooks");
  await modal
    .getByRole("combobox", { name: "Pickup location" })
    .selectOption("Library");
  await modal.getByLabel("Price").fill("0");
  await modal.getByRole("button", { name: "Publish listing" }).click();
  await expect(modal.getByLabel("Price")).toBeFocused();
  await modal.getByLabel("Price").fill("25");
  await modal.getByRole("button", { name: "Publish listing" }).click();
  await page.getByRole("heading", { name: title }).click();
  await modal.getByText("Edit listing").click();
  await expect(areas).toContainText("Law");
  await expect(areas).toContainText("Business");
  await expect(modal.getByLabel("Course year")).toHaveValue("3");
  await areas.getByRole("button", { name: "Use automatic" }).click();
  await modal.getByLabel("Title", { exact: true }).fill(title + " · Ruler");
  await modal.getByLabel("Price").fill("22");
  await modal.getByText("Save changes").click();
  await expect(modal.getByText("$22")).toBeVisible();
  await expect(modal.getByText("Architecture", { exact: true })).toBeVisible();
  await modal
    .getByRole("combobox", { name: "Availability" })
    .selectOption("sold");
  await expect(modal.getByText("sold", { exact: true })).toBeVisible();
  await expect(
    modal.getByRole("combobox", { name: "Availability" }),
  ).toHaveCount(0);
  await modal.getByLabel("Close").click();
  await page.getByRole("button", { name: "Browse" }).click();
  await expect(page.getByRole("heading", { level: 1 })).toContainText("Campus");
  await page.getByRole("searchbox").fill(title);
  await expect(page.getByText("No items match these filters.")).toBeVisible();
});
test("another tab switches accounts without showing the previous owner’s listings", async ({
  page,
  context,
}) => {
  await signIn(page, "Student");
  await page.getByRole("button", { name: "My listings" }).click();
  await expect(
    page.getByRole("heading", { name: "Green canvas backpack" }),
  ).toBeVisible();
  const second = await context.newPage();
  await second.goto("/");
  await second.getByRole("button", { name: "Account menu" }).click();
  await second.getByText("Sign out", { exact: true }).click();
  await expect(page).toHaveURL("/login");
  await expect(page.getByRole("button", { name: "Student" })).toBeVisible();
  await signIn(second, "Lecturer");
  await expect(page).toHaveURL("/home");
  await page.getByRole("button", { name: "My listings" }).click();
  await expect(
    page.getByRole("heading", { name: "My listings", exact: true }),
  ).toBeVisible();
  await expect(
    page.getByRole("heading", { name: "13-inch silver laptop" }),
  ).toBeVisible();
  await expect(
    page.getByRole("heading", { name: "Green canvas backpack" }),
  ).toHaveCount(0);
});

test("donor can release an uncollected copy after approval", async ({
  page,
  playwright,
}) => {
  const student = await member(playwright.request, "student");
  const staff = await member(playwright.request, "staff");
  const [book] = await (await student.call("listings?q=Python")).json();
  const r = await (
    await student.call("listings/" + book.id + "/requests", "POST")
  ).json();
  try {
    expect(
      (
        await staff.call("requests/" + r.id, "PATCH", { action: "approve" })
      ).status(),
    ).toBe(200);
    await signIn(page, "Staff");
    await page.getByRole("button", { name: "Requests" }).click();
    const row = page
      .getByRole("article")
      .filter({ hasText: "Python programming books" })
      .filter({ hasText: "Approved" })
      .first();
    await row.getByRole("button", { name: "Release copy" }).click();
    await page
      .getByRole("dialog")
      .getByRole("button", { name: "Confirm release" })
      .click();
    await expect(
      page
        .getByRole("article")
        .filter({ hasText: "Python programming books" })
        .first(),
    ).toContainText("3 available");
  } finally {
    await student.call("requests/" + r.id, "PATCH", { action: "cancel" });
    await Promise.all([student.client.dispose(), staff.client.dispose()]);
  }
});
test("a seller can report a buyer directly from chat", async ({
  page,
  playwright,
}) => {
  const buyer = await member(playwright.request, "student");
  const [item] = await (await buyer.call("listings?q=laptop")).json();
  const chat = await (
    await buyer.call("listings/" + item.id + "/conversations", "POST", {
      body: "Is it available?",
    })
  ).json();
  await buyer.client.dispose();
  await signIn(page, "Lecturer");
  await page.goto("/home#messages/" + chat.id);
  await page.getByRole("button", { name: "Report member" }).click();
  const dialog = page.getByRole("dialog");
  await expect(dialog).toContainText("Dara Sok");
  await dialog.getByLabel("Reason").fill("Test report for review");
  const response = page.waitForResponse(
    (r) => r.url().endsWith("/api/reports") && r.request().method() === "POST",
  );
  await dialog.getByText("Submit report").click();
  expect((await response).status()).toBe(201);
  await expect(dialog).toHaveCount(0);
});
test("filtering by free book and pickup location narrows results, then clearing restores the catalog", async ({
  page,
}) => {
  await signIn(page, "Student");
  await page.getByRole("button", { name: "Free", exact: true }).click();
  await page.getByRole("button", { name: "Filters", exact: true }).click();
  const dialog = page.getByRole("dialog");
  await dialog
    .getByRole("combobox", { name: "Category" })
    .selectOption("Books");
  await dialog
    .getByRole("combobox", { name: "Pickup location" })
    .selectOption("DCS Room");
  await dialog.getByRole("button", { name: "Apply filters" }).click();
  await expect(page.getByRole("article")).toHaveCount(1);
  await expect(page.getByRole("article")).toContainText(
    "Python programming books",
  );
  await page.getByRole("searchbox").fill("laptop");
  await page.getByText("Clear search and filters").click();
  await expect(
    page.getByRole("heading", { name: "13-inch silver laptop" }),
  ).toBeVisible();
});

test("a mobile seller can clear a rejected upload without losing the draft", async ({
  page,
}) => {
  await page.setViewportSize({ width: 375, height: 812 });
  await signIn(page, "Student");
  await page.getByRole("button", { name: "Post item" }).click();
  const form = page.getByRole("dialog");
  await form.getByLabel("Title", { exact: true }).fill("My backpack");
  await form.locator("input[type=file]").setInputFiles({
    name: "notes.txt",
    mimeType: "text/plain",
    buffer: Buffer.from("notes"),
  });
  await expect(form.getByText(/Choose up to five/)).toBeVisible();
  await form.getByRole("button", { name: "Clear selection" }).click();
  await expect(form.getByLabel("Title", { exact: true })).toHaveValue(
    "My backpack",
  );
  await expect(
    form.getByRole("button", { name: "Publish listing" }),
  ).toBeEnabled();
});
test("moderation tab leaves private data behind when another tab signs out", async ({
  page,
  context,
}) => {
  await signIn(page, "Administrator");
  const consolePage = await context.newPage();
  await consolePage.goto(backend + "/admin");
  await expect(
    consolePage.getByRole("heading", { name: "Management System" }),
  ).toBeVisible();
  await page.bringToFront();
  await page.getByRole("button", { name: "Account menu" }).click();
  await page.getByText("Sign out", { exact: true }).click();
  await expect(page).toHaveURL("/login");
  await consolePage.bringToFront();
  await expect(consolePage).toHaveURL(site + "/login", {
    timeout: 8000,
  });
  await expect(
    consolePage.getByRole("heading", { name: "Management System" }),
  ).toHaveCount(0);
});

test("an incoming message in another chat preserves the current desktop draft", async ({
  page,
  playwright,
}) => {
  const buyer = await member(playwright.request, "student");
  try {
    const [laptop] = await (await buyer.call("listings?q=laptop")).json();
    const [camera] = await (await buyer.call("listings?q=camera")).json();
    const send = (id: number, body: string) =>
      buyer.call("listings/" + id + "/conversations", "POST", { body });
    await send(laptop.id, "Is pickup available?");
    await signIn(page, "Lecturer");
    await page.getByRole("button", { name: "Messages" }).click();
    const draft = page.getByPlaceholder("Write a message…");
    await draft.fill("Meet me in Room G_102");
    const update = "Is the camera still available?";
    await send(camera.id, update);
    await expect(
      page.getByLabel("Conversations").getByText(update),
    ).toBeVisible();
    await expect(draft).toHaveValue("Meet me in Room G_102");
    const sidebar = page.getByLabel("Conversations", { exact: true });
    const search = page.getByRole("searchbox", {
      name: "Search conversations",
    });
    await search.fill("camera");
    await expect(sidebar.getByText(laptop.title)).toHaveCount(0);
    await expect(sidebar.getByText(camera.title)).toBeVisible();
    await expect(draft).toHaveValue("Meet me in Room G_102");
  } finally {
    await buyer.client.dispose();
  }
});

test("blocking keeps the conversation readable and unblocking restores messaging", async ({
  page,
  playwright,
}) => {
  const buyer = await member(playwright.request, "student");
  const [item] = await (await buyer.call("listings?q=laptop")).json();
  const path = "blocks/" + item.owner.id;
  try {
    const body = "Does the laptop include a charger? " + Date.now();
    const chat = await (
      await buyer.call("listings/" + item.id + "/conversations", "POST", {
        body,
      })
    ).json();
    await signIn(page, "Student");
    await page.goto("/home#messages/" + chat.id);
    await page
      .getByRole("button", { name: "Block member", exact: true })
      .click();
    await expect(
      page.getByRole("button", { name: "Unblock member" }),
    ).toBeVisible();
    await expect(page.getByRole("log")).toContainText(body);
    await expect(
      page.getByRole("button", { name: "Report member" }),
    ).toBeVisible();
    await expect(
      page.getByRole("button", { name: "Send message" }),
    ).toHaveCount(0);
    await page.getByRole("button", { name: "Unblock member" }).click();
    await expect(
      page.getByRole("button", { name: "Send message" }),
    ).toBeVisible();
  } finally {
    await buyer.call(path, "DELETE");
    await buyer.client.dispose();
  }
});

test("PostgreSQL sorts donations as free among paid items in either direction", async ({
  playwright,
}) => {
  const memberSession = await member(playwright.request, "student");
  try {
    for (const direction of ["asc", "desc"]) {
      const result = await memberSession.call(
        "listings?sort=price_" + direction,
      );
      expect(result.status()).toBe(200);
      const prices = (await result.json()).map(
        (item: { price: number | null }) => Number(item.price),
      );
      expect(prices).toContain(0);
      expect(prices.some((price: number) => price > 0)).toBe(true);
      expect(prices).toEqual(
        [...prices].sort((a, b) => (direction === "asc" ? a - b : b - a)),
      );
    }
  } finally {
    await memberSession.client.dispose();
  }
});

test("marketplace cards show the poster and sort or filter by category and studies", async ({
  page,
}) => {
  await signIn(page, "Lecturer");
  const cards = page.getByRole("article");
  const headphones = cards.filter({ hasText: "Wireless headphones" });
  await expect(headphones).toContainText("Electronics");
  await expect(headphones).toContainText("Dara Sok");
  await expect(headphones).toContainText("Year 3 · Architecture");
  await expect(headphones.locator("header").getByText("Student")).toBeVisible();
  const lecturer = cards
    .filter({ hasText: "13-inch silver laptop" })
    .locator("header");
  await expect(lecturer).toContainText("Sopheak Lim");
  await expect(lecturer.getByText("Lecturer", { exact: true })).toBeVisible();
  await expect(lecturer).toContainText("Computer Science");
  const sort = page.getByRole("combobox", { name: "Sort listings" });
  for (const [key, value] of [
    ["category", "Bags"],
    ["poster", "Dara Sok"],
    ["study_year", "Year 3"],
    ["major", "Architecture"],
  ]) {
    const result = page.waitForResponse((r) =>
      r.url().includes("/listings?sort=" + key),
    );
    await sort.selectOption(key);
    expect((await result).status()).toBe(200);
    await expect(cards.first()).toContainText(value);
  }
  await page.getByRole("button", { name: "Item types", exact: true }).click();
  await page
    .getByRole("group", { name: "Browse by category" })
    .getByRole("button", { name: "Bags", exact: true })
    .click();
  await expect(cards).toHaveCount(1);
  await page.getByRole("button", { name: /Filters/ }).click();
  const dialog = page.getByRole("dialog");
  await dialog.getByLabel("Study year").selectOption("3");
  await dialog.getByRole("button", { name: "Choose major" }).click();
  await page.getByRole("option", { name: "Architecture", exact: true }).click();
  await dialog.getByRole("button", { name: "Apply filters" }).click();
  const search = page.waitForResponse((response) => {
    const url = new URL(response.url());
    return (
      url.pathname === "/api/listings" && url.searchParams.get("q") === "Dara"
    );
  });
  await page.getByRole("searchbox").fill("Dara");
  const response = await search;
  expect(response.status()).toBe(200);
  expect(
    Object.fromEntries(new URL(response.url()).searchParams),
  ).toMatchObject({
    category: "Bags",
    study_year: "3",
    major: "Architecture",
  });
  await expect(cards).toHaveCount(1);
  await cards.getByRole("heading").click();
  await expect(dialog).toContainText("Year 3 · Architecture");
  await expect(dialog).not.toContainText("demo-student");
});

test("a major shortcut filters Browse and a bookmarked query survives sign in", async ({
  page,
}) => {
  await signIn(page, "Lecturer");
  await page.getByRole("button", { name: "Filter by major" }).click();
  const picker = page.getByRole("dialog", { name: "Choose a major" });
  const input = picker.getByRole("combobox", { name: "Search majors" });
  await expect(picker.getByRole("option").nth(1)).toHaveAccessibleName(
    "Architecture",
  );
  await input.fill("CS");
  await expect(picker.getByRole("option").first()).toHaveAccessibleName(
    "Computer Science CS",
  );
  await expect(picker.getByText("No listings yet")).toBeVisible();
  await input.fill("វិទ្យាសាស្ត្រកុំព្យូទ័រ");
  await expect(
    picker.getByRole("option", { name: "Computer Science CS", exact: true }),
  ).toBeVisible();
  await input.fill("arch");
  await input.press("Enter");
  await expect(page.getByRole("article").first()).toContainText("Dara Sok");
  await page
    .getByRole("combobox", { name: "Sort listings" })
    .selectOption("major");
  const searched = page.waitForResponse(
    (response) => new URL(response.url()).searchParams.get("q") === "Dara Sok",
  );
  await page.getByRole("searchbox").fill("Dara Sok");
  expect((await searched).ok()).toBe(true);
  await expect(page.getByRole("article").first()).toContainText("Architecture");
  const url = new URL(page.url());
  expect(Object.fromEntries(url.searchParams)).toEqual({
    major: "Architecture",
    sort: "major",
  });
  await page.getByRole("button", { name: "Account menu" }).click();
  await page.getByText("Sign out", { exact: true }).click();
  await expect(page).toHaveURL("/login");
  await page.goto(url.href);
  await page.getByRole("button", { name: /Student/ }).click();
  await expect(
    page.getByRole("combobox", { name: "Sort listings" }),
  ).toHaveValue("major");
  await expect(page.getByRole("article").first()).toContainText("Architecture");
  await page
    .getByRole("button", { name: "Seller · Architecture", exact: true })
    .click();
  await expect(page).not.toHaveURL(/major=Architecture/);
  await expect(
    page.getByRole("heading", { name: "13-inch silver laptop" }),
  ).toBeVisible();
});

test("study areas classify items across sellers and combine with item types on a phone", async ({
  page,
}) => {
  await page.setViewportSize({ width: 375, height: 812 });
  await signIn(page, "Student");
  const areas = page.getByRole("group", { name: "Browse by study area" });
  const tech = areas.getByRole("button", { name: "IT & Software" });
  await expect(tech).toBeVisible({ timeout: 3500 });
  await tech.click();
  const cards = page.getByRole("article");
  await expect(cards.filter({ hasText: "silver laptop" })).toContainText(
    "Lecturer",
  );
  await expect(
    cards.filter({ hasText: "Python programming books" }),
  ).toContainText("Staff");
  await expect(cards.filter({ hasText: "Green canvas backpack" })).toHaveCount(
    0,
  );
  await page.getByRole("button", { name: "Item types", exact: true }).click();
  await page
    .getByRole("group", { name: "Browse by category" })
    .getByRole("button", { name: "Books", exact: true })
    .click();
  await expect(cards).toHaveCount(1);
  await expect(cards).toContainText("Python programming books");
  await page.reload();
  await expect(cards).toHaveCount(1);
  expect(Object.fromEntries(new URL(page.url()).searchParams)).toMatchObject({
    study_area: "IT & Software",
    category: "Books",
  });
  await page.getByRole("button", { name: "Clear all" }).click();
  await page.getByRole("button", { name: "Study areas", exact: true }).click();
  await areas.getByRole("button", { name: "More study areas" }).click();
  await page
    .getByRole("dialog")
    .getByRole("button", { name: "Civil Engineering" })
    .click();
  await expect(page).toHaveURL(/study_area=Civil\+Engineering/);
  await page
    .getByRole("button", { name: "Filters", exact: false })
    .first()
    .click();
  await expect(page.getByRole("dialog").getByLabel("Study area")).toHaveValue(
    "Civil Engineering",
  );
  await page.keyboard.press("Escape");
  await page.getByRole("button", { name: "Post item" }).click();
  const form = page.getByRole("dialog");
  const title = form.getByLabel("Title", { exact: true });
  const field = form.getByRole("group", { name: "Study areas" });
  const preview = field.getByRole("status");
  await title.fill("T-square and ruler");
  await expect(preview).toContainText("Architecture");
  await title.fill("Digital multimeter");
  await expect(preview).toContainText("Electrical");
  await field.getByRole("button", { name: "Edit areas" }).click();
  await field.getByRole("checkbox", { name: "Pharmacy" }).check();
  await title.fill("Laptop");
  await expect(preview).toContainText("Pharmacy");
  await expect(preview).not.toContainText("Architecture");
  await field.getByRole("button", { name: "Use automatic" }).click();
  await expect(preview).toContainText("IT & Software");
  await expect(preview).toContainText("Architecture");
  await title.fill("Lecture notes");
  await form
    .getByRole("combobox", { name: "Category", exact: true })
    .selectOption("Books");
  await expect(preview).toContainText("Architecture");
  await form.getByLabel("Description").fill("Commercial law");
  await expect(preview).toContainText("Law");
  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(
    375,
  );
});

test("For You ranks multi-area items on mobile and All items restores the marketplace", async ({
  page,
  playwright,
}) => {
  const seller = await member(playwright.request, "staff");
  const title = "Year three model kit " + Date.now();
  const offer = await seller.call("listings", "POST", {
    title,
    description: "Includes instructions",
    location: "Library",
    category: "Other",
    condition: "Good",
    price: 5,
    currency: "USD",
    type: "sale",
    study_areas: ["Civil Engineering", "Architecture"],
    target_year: 3,
  });
  expect(offer.status()).toBe(201);
  const item = await offer.json();
  try {
    await page.setViewportSize({ width: 360, height: 820 });
    await signIn(page, "Student");
    const nav = page.getByRole("group", { name: "Browse by" });
    await nav.getByRole("button", { name: "For You" }).click({ timeout: 4000 });
    await expect(page).toHaveURL(/sort=for_you/);
    await expect(
      page.getByRole("region", { name: "Recommendations" }),
    ).toContainText("Architecture");
    const cards = page.getByRole("article");
    await expect(cards.first()).toContainText(title);
    await expect(cards.first()).toContainText("Year 3");
    await expect(cards.first()).toContainText("Architecture");
    await expect(cards.filter({ hasText: "Dara Sok" })).toHaveCount(0);
    await page.reload();
    await expect(nav.getByRole("button", { name: "For You" })).toHaveAttribute(
      "aria-pressed",
      "true",
    );
    await expect(cards.first()).toContainText(title);
    await nav.getByRole("button", { name: "All items" }).click();
    await expect(page).not.toHaveURL(/sort=for_you/);
    await expect(cards.filter({ hasText: "Dara Sok" }).first()).toBeVisible();
    await nav.getByRole("button", { name: "Study areas" }).click();
    await page
      .getByRole("button", { name: "Architecture", exact: true })
      .click();
    await expect(cards.filter({ hasText: title })).toHaveCount(1);
    expect(
      await page.evaluate(() => document.documentElement.scrollWidth),
    ).toBe(360);
  } finally {
    await seller.call("listings/" + item.id, "DELETE");
    await seller.client.dispose();
  }
});
