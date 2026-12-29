import { expect, test, type Page } from "@playwright/test";

const created_at = "2030-11-01T00:45:00Z";
const student = {
  id: 10,
  name: "Dara Sok",
  role: "student",
  department: "Architecture",
  major: "Architecture",
  study_year: 3,
  panel_access: false,
};
const donor = {
  id: 11,
  name: "Malis Chan",
  role: "staff",
  department: "Library Services",
  major: null,
  study_year: null,
};
const book = {
  id: 12,
  title: "Campus handbook",
  type: "donation",
  owner: donor,
  category: "Books",
  condition: "Good",
  description: "Paperback",
  price: null,
  currency: null,
  quantity: 2,
  available_quantity: 2,
  location: "Library",
  collection_times: "Friday",
  instructions: null,
  status: "available",
  moderation_status: "visible",
  can_appeal: false,
  saved: false,
  photos: [],
  created_at,
};
const request = {
  id: 22,
  listing: book,
  requester: student,
  status: "pending",
  created_at,
  location: null,
  collection_times: null,
  deadline_at: null,
  pause_reason: null,
  proposal: null,
  can_accept: false,
  can_propose: false,
};
const chat = {
  id: 42,
  listing_id: book.id,
  title: book.title,
  other: donor,
  last_message: "Message 52",
  updated_at: created_at,
  status: "available",
  can_message: true,
  blocked_by_me: false,
};
const note = {
  id: 8,
  body: "Message received",
  read_at: null,
  created_at,
  action: null,
  listing_id: 12,
  conversation_id: 42,
};

// Deliberately keep older private records off the first page of each feed.
async function fixtures(
  page: Page,
  pages: Record<string, unknown>,
  more: string[],
) {
  const records: Record<string, unknown> = {
    session: { user: student, demo: true, category_suggestions: false },
    notifications: [],
    ...pages,
  };
  await page.route("**/api/**", (route) => {
    const url = new URL(route.request().url());
    const key = url.pathname.slice(5) + url.search;
    if (!(key in records)) return route.fulfill({ status: 404, json: {} });
    return route.fulfill({
      json: records[key],
      headers: {
        "Access-Control-Expose-Headers": "X-Has-More",
        "X-Has-More": more.includes(key) ? "1" : "0",
      },
    });
  });
}

test("an older inbox link opens directly and prepending messages preserves reading position and draft", async ({
  page,
}) => {
  const message = (id: number) => ({
    id,
    sender_id: donor.id,
    body: "Message " + id,
    created_at,
  });
  const path = "conversations/42/messages";
  await fixtures(
    page,
    {
      conversations: [
        { ...chat, id: 43, listing_id: 13, title: "Another book" },
      ],
      "conversations?conversation_id=42": [chat],
      "conversations?page=2": [chat],
      [path]: Array.from({ length: 50 }, (_, i) => message(i + 3)),
      [path + "?page=2"]: [message(1), message(2)],
    },
    ["conversations", path],
  );
  await page.goto("/home#messages/42");
  const log = page.getByRole("log");
  await expect(log.getByText("Message 52", { exact: true })).toBeInViewport();
  const composer = page.getByRole("textbox", { name: "Message" });
  await composer.fill("Friday works");
  await log.evaluate((node) => {
    node.scrollTop = 0;
  });
  const anchor = log.getByText("Message 3", { exact: true });
  const top = () => anchor.evaluate((node) => node.getBoundingClientRect().top);
  const before = await top();
  await log.getByRole("button", { name: "Load older messages" }).click();
  await expect(log.locator("p").first()).toHaveText("Message 1");
  await expect(log.locator("p").last()).toHaveText("Message 52");
  await expect
    .poll(async () => Math.abs((await top()) - before))
    .toBeLessThan(2);
  await page.getByRole("button", { name: "Load more conversations" }).click();
  await expect(
    page.getByRole("button", { name: "Load more conversations" }),
  ).toHaveCount(0);
  await expect(
    page.getByLabel("Conversations").getByText(book.title),
  ).toHaveCount(1);
  await expect(composer).toHaveValue("Friday works");
});

test("listing details find an existing request and blocked chat outside the loaded activity pages", async ({
  page,
}) => {
  await page.setViewportSize({ width: 375, height: 812 });
  await fixtures(
    page,
    {
      requests: [],
      "listings/12": { ...book, blocked_by_me: true },
      "requests?listing_id=12&open=1": [request],
      "conversations?listing_id=12": [
        { ...chat, blocked_by_me: true, can_message: false },
      ],
    },
    [],
  );
  await page.goto("/home#requests/12");
  const dialog = page.getByRole("dialog");
  await expect(dialog).toContainText("Request pending");
  await expect(
    dialog.getByRole("button", { name: "View conversation" }),
  ).toBeVisible();
  await expect(
    dialog.getByRole("button", { name: "Message donor" }),
  ).toHaveCount(0);
});

test("presence updates in the inbox and open chat without disturbing a draft", async ({
  page,
}) => {
  await page.clock.install();
  const contact = { ...chat, other_online: true as boolean | null };
  await fixtures(
    page,
    {
      conversations: [contact],
      "conversations/42/messages": [],
      "listings/12": book,
    },
    [],
  );
  await page.goto("/home#messages/42");
  const inbox = page.getByLabel("Conversations", { exact: true });
  const thread = page.getByLabel("Conversation with " + donor.name);
  const composer = page.getByRole("textbox", { name: "Message" });
  await composer.fill("See you soon");
  await expect(inbox.getByText("Online")).toBeVisible();
  await expect(thread.getByText("Online")).toBeVisible();
  contact.other_online = false;
  await page.clock.fastForward(16_000);
  await expect(inbox.getByText("Offline")).toBeVisible();
  await expect(thread.getByText("Offline")).toBeVisible();
  await page.setViewportSize({ width: 320, height: 640 });
  await expect(thread.getByText("Offline")).toBeInViewport({ ratio: 1 });
  contact.other_online = null;
  await page.clock.fastForward(16_000);
  await expect(thread.getByText(/^(Online|Offline)$/)).toHaveCount(0);
  await expect(composer).toHaveValue("See you soon");
});

test("a refresh that pushes the open chat off the page preserves the draft", async ({
  page,
}) => {
  await page.clock.install();
  const chats = [chat];
  await fixtures(
    page,
    {
      conversations: chats,
      "conversations?conversation_id=42": [chat],
      "conversations/42/messages": [
        { id: 52, sender_id: donor.id, body: chat.last_message, created_at },
      ],
    },
    ["conversations"],
  );
  await page.goto("/home#messages/42");
  const composer = page.getByRole("textbox", { name: "Message" });
  await composer.fill("Please reserve one copy");
  chats[0] = { ...chat, id: 43, listing_id: 13, title: "Another book" };
  // Trigger the inbox's normal refresh without invalidating unrelated feeds.
  await page.clock.fastForward(16_000);
  const sidebar = page.getByLabel("Conversations");
  await expect(sidebar.getByText("Another book")).toBeVisible();
  await expect(sidebar.getByText(book.title)).toBeVisible();
  await expect(composer).toHaveValue("Please reserve one copy");
});

test("requests survive a failed next page and older notifications remain reachable on mobile", async ({
  page,
}) => {
  await page.setViewportSize({ width: 375, height: 812 });
  await fixtures(
    page,
    {
      requests: [request],
      "requests?page=2": [
        {
          ...request,
          id: 21,
          listing: { ...book, id: 9, title: "Older book" },
        },
      ],
      notifications: [note],
      "notifications?page=2": [
        { ...note, id: 7, body: "Earlier message", read_at: created_at },
      ],
    },
    ["requests", "notifications"],
  );
  await page.route(
    "**/api/requests?page=2",
    (route) => route.fulfill({ status: 503, json: {} }),
    { times: 1 },
  );
  await page.goto("/home#requests");
  await page.getByRole("button", { name: "Load more requests" }).click();
  await expect(page.getByRole("article")).toContainText(book.title);
  await page.getByRole("button", { name: "Retry loading requests" }).click();
  await expect(page.getByRole("article")).toHaveCount(2);
  await expect(page.getByRole("article").last()).toContainText("Older book");
  await page.getByRole("button", { name: /Notifications/ }).click();
  await page.getByRole("button", { name: "Load more notifications" }).click();
  await expect(page.getByRole("dialog")).toContainText("Earlier message");
  await expect(
    page.getByRole("button", { name: "Load more notifications" }),
  ).toHaveCount(0);
  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(
    375,
  );
});

test("search finds a conversation and preserves each draft across chats and listing previews", async ({
  page,
}) => {
  const second = { ...chat, id: 43, listing_id: 13, title: "Another book" };
  const messages = [{ id: 1, body: "Hello", sender_id: donor.id, created_at }];
  await fixtures(
    page,
    {
      conversations: [chat, second],
      "conversations?q=Another": [second],
      "conversations/42/messages": messages,
      "conversations/43/messages": messages,
      "listings/12": book,
      "requests?listing_id=12&open=1": [],
      "conversations?listing_id=12": [chat],
    },
    [],
  );
  await page.goto("/home#messages/42");
  const input = page.getByPlaceholder("Write a message…");
  await input.fill("Can I pick it up");
  await input.press("Shift+Enter");
  await input.pressSequentially("Friday?");
  const draft = "Can I pick it up\nFriday?";
  await expect(input).toHaveValue(draft);
  const search = page.getByRole("searchbox", { name: "Search conversations" });
  await search.fill("Another");
  const sidebar = page.getByLabel("Conversations", { exact: true });
  await expect(sidebar.getByText(book.title)).toHaveCount(0);
  await sidebar.getByText(second.title).click();
  await expect(input).toHaveValue("");
  await input.fill("My second draft");
  await page.getByRole("button", { name: "Clear conversation search" }).click();
  await sidebar.getByText(book.title).click();
  await expect(input).toHaveValue(draft);
  await page.getByRole("button", { name: /View listing/ }).click();
  await expect(page.getByRole("dialog")).toContainText(book.title);
  await page.keyboard.press("Escape");
  await expect(input).toHaveValue(draft);
  await expect(page).toHaveURL(/#messages\/42$/);
});

test("empty inbox links to Browse", async ({ page }) => {
  await fixtures(
    page,
    { conversations: [], listings: [], options: { categories: [] } },
    [],
  );
  await page.goto("/home#messages");
  await page.getByRole("button", { name: "Browse listings" }).click();
  await expect(
    page.getByRole("searchbox", { name: "Search listings" }),
  ).toBeVisible();
});

test("quick replies are editable and composition never sends an unfinished message", async ({
  page,
}) => {
  await page.setViewportSize({ width: 375, height: 812 });
  const path = "conversations/42/messages";
  const rows = [{ id: 1, sender_id: donor.id, body: "Hi", created_at }];
  await fixtures(
    page,
    { conversations: [chat], [path]: rows, "listings/12": book },
    [],
  );
  const posts: string[] = [];
  await page.route("**/api/" + path, (route) => {
    if (route.request().method() !== "POST") return route.fallback();
    const body = route.request().postDataJSON().body;
    posts.push(body);
    const sent = {
      id: posts.length + 1,
      sender_id: student.id,
      body,
      created_at,
    };
    rows.push(sent);
    return route.fulfill({ json: sent });
  });
  await page.goto("/home#messages");
  await page.getByText(book.title).first().click();
  const input = page.getByPlaceholder("Write a message…");
  await page.getByRole("button", { name: "Quick replies" }).click();
  await page
    .getByRole("menuitem", { name: "What time works for you?" })
    .click();
  await expect(input).toHaveValue("What time works for you?");
  await input.fill("សួស្តី");
  await input.dispatchEvent("keydown", {
    key: "Enter",
    isComposing: true,
    bubbles: true,
  });
  await input.press("Shift+Enter");
  await input.pressSequentially("Thank you!");
  expect(posts).toEqual([]);
  await input.press("Enter");
  await expect(input).toHaveValue("");
  expect(posts).toEqual(["សួស្តី\nThank you!"]);
  await expect(
    page.getByRole("log").getByText("Thank you!", { exact: false }),
  ).toBeVisible();
});

test("rotating a narrow phone keeps the latest reply in view", async ({
  page,
}) => {
  await page.setViewportSize({ width: 320, height: 680 });
  const rows = Array.from({ length: 7 }, (_, i) => ({
    id: i + 1,
    sender_id: donor.id,
    body: "Meet at the library on Friday at " + (i + 1) + " PM",
    created_at,
  }));
  await fixtures(
    page,
    {
      conversations: [chat],
      "conversations/42/messages": rows,
      "listings/12": book,
    },
    [],
  );
  await page.goto("/home#messages/42");
  const latest = page.getByRole("log").getByText(rows[6].body);
  await expect(latest).toBeInViewport({ ratio: 1 });
  await page.setViewportSize({ width: 844, height: 390 });
  await expect(page.getByRole("textbox", { name: "Message" })).toBeInViewport();
  await expect(latest).toBeInViewport({ ratio: 1 });
});

test("incoming messages keep the reading position until the reader jumps to the latest", async ({
  page,
}) => {
  await page.clock.install();
  const rows = Array.from({ length: 25 }, (_, i) => ({
    id: i + 1,
    sender_id: donor.id,
    body: "Pickup " + (i + 1),
    created_at,
  }));
  await fixtures(
    page,
    {
      conversations: [chat],
      "conversations/42/messages": rows,
      "listings/12": book,
    },
    [],
  );
  await page.goto("/home#messages/42");
  const log = page.getByRole("log");
  await expect(log.getByText("Pickup 25")).toBeInViewport();
  await log.evaluate((el) => {
    el.scrollTop = 0;
  });
  const jump = page.getByRole("button", { name: "Jump to latest message" });
  await expect(jump).toBeVisible();
  rows.push({ id: 26, sender_id: donor.id, body: "Pickup 26", created_at });
  await page.clock.fastForward(13000);
  await expect(log.getByText("Pickup 26")).toBeAttached();
  await expect(log.getByText("Pickup 1", { exact: true })).toBeInViewport();
  await jump.click();
  await expect(log.getByText("Pickup 26")).toBeInViewport();
  await expect(jump).toHaveCount(0);
});
