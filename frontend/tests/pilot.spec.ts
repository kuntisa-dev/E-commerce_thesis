import { test, expect, type Page } from "@playwright/test";

test.use({ timezoneId: "America/Chicago" });

// Exercise the browser against deterministic private states without changing
// campus settings or removing anyone's posts in the shared demo database.
const me = {
  id: 10,
  name: "Dara Sok",
  role: "student",
  department: "Architecture",
};
const other = {
  id: 11,
  name: "Malis Chan",
  role: "staff",
  department: "Library Services",
};
const created_at = "2030-11-01T00:45:00Z";
const book = {
  id: 12,
  title: "Introduction to Python",
  owner: me,
  type: "donation",
  category: "Books",
  description: "Three copies",
  condition: "Good",
  status: "reserved",
  moderation_status: "visible",
  can_appeal: false,
  quantity: 3,
  price: null,
  currency: null,
  available_quantity: 0,
  saved: false,
  photos: [],
  location: "DCS Room",
  collection_times: "Monday afternoons",
  instructions: null,
  created_at,
};
const paused = {
  id: 22,
  listing: book,
  requester: other,
  status: "paused",
  created_at,
  location: book.location,
  collection_times: book.collection_times,
  deadline_at: null,
  pause_reason: "Room closed",
  can_accept: false,
  can_propose: true,
  proposal: null,
};
const session = {
  user: { ...me, panel_access: false },
  demo: true,
  category_suggestions: true,
};
const options = {
  categories: ["Books", "Other"],
  locations: ["Library"],
  category_ids: { Books: 5, Other: 2 },
};
const api = "http://127.0.0.1:8000/api/";
async function fixtures(page: Page, data: Record<string, unknown> = {}) {
  const records: Record<string, unknown> = {
    session,
    options,
    notifications: [],
    listings: [],
    ...data,
  };
  await page.route(api + "**", async (route) => {
    const request = route.request();
    const key = new URL(request.url()).pathname.slice(5);
    if (request.method() === "GET" && key in records)
      return route.fulfill({ json: records[key] });
    return route.fulfill({ status: 403, json: { message: "Unavailable" } });
  });
}
function button(page: Page, name: string) {
  return page.getByRole("button", { name, exact: true });
}
test("failed verification stays on login and allows a retry without showing private content", async ({
  page,
}) => {
  await fixtures(page, { session: { ...session, user: null } });
  await page.route("**/sanctum/csrf-cookie", (route) =>
    route.fulfill({ status: 204 }),
  );
  await page.goto("/home");
  await expect(page).toHaveURL("/login");
  await page.getByRole("button", { name: "Student" }).click();
  await expect(page.getByText("Unavailable")).toBeVisible();
  await expect(page).toHaveURL("/login");
  await expect(page.getByRole("button", { name: "Student" })).toBeEnabled();
  await expect(page.getByRole("searchbox")).toHaveCount(0);
});
test("management link follows the signed-in member's panel permission", async ({
  page,
}) => {
  for (const panel_access of [true, false]) {
    await fixtures(page, {
      session: { ...session, user: { ...me, panel_access } },
    });
    await page.goto("/");
    await expect(page).toHaveURL("/home");
    await page.getByRole("button", { name: /Account menu/ }).click();
    await expect(
      page.getByRole("menuitem", { name: "Management System" }),
    ).toHaveCount(panel_access ? 1 : 0);
  }
});
test("category preview sends reviewed text only, allows dismissal, acceptance and manual correction", async ({
  page,
}) => {
  await fixtures(page);
  const sent: unknown[] = [];
  await page.route(api + "category-suggestion", (route) => {
    sent.push(route.request().postDataJSON());
    return route.fulfill({ json: { category: "Books", category_id: 5 } });
  });
  await page.goto("/");
  await button(page, "Post item").click();
  const category = page.getByRole("combobox", { name: "Category" });
  await category.selectOption("Other");
  await page.getByLabel("Title", { exact: true }).fill("Python textbook");
  await page
    .getByLabel("Description")
    .fill("Contact me at private@example.com");
  await button(page, "Suggest category").click();
  const preview = page.getByLabel("Text to review");
  await expect(preview).toHaveValue("Python textbook");
  await preview.fill("Python textbook, 3rd edition");
  expect(sent).toHaveLength(0);
  await button(page, "Get suggestion").click();
  await button(page, "Dismiss").click();
  await expect(category).toHaveValue("Other");
  expect(sent).toEqual([{ text: "Python textbook, 3rd edition" }]);
  await button(page, "Suggest category").click();
  await button(page, "Get suggestion").click();
  await button(page, "Use Books").click();
  await expect(category).toHaveValue("Books");
  await category.selectOption("Other");
  await expect(page.getByLabel("Description")).toHaveValue(
    "Contact me at private@example.com",
  );
});
test("invalid suggestions and private text leave the draft and manual category intact", async ({
  page,
}) => {
  await fixtures(page);
  await page.route(api + "category-suggestion", (route) =>
    route.fulfill({ json: { category: "Books", category_id: 2 } }),
  );
  await page.goto("/");
  await button(page, "Post item").click();
  await page.getByLabel("Title", { exact: true }).fill("Python textbook");
  await button(page, "Suggest category").click();
  const preview = page.getByLabel("Text to review");
  await preview.fill("Email me at student@example.com");
  await expect(button(page, "Get suggestion")).toBeDisabled();
  await preview.fill("Python textbook");
  await button(page, "Get suggestion").click();
  await expect(page.getByRole("dialog")).toContainText(
    /suggestion unavailable/i,
  );
  await expect(page.getByLabel("Title", { exact: true })).toHaveValue(
    "Python textbook",
  );
  await page.getByRole("combobox", { name: "Category" }).selectOption("Other");
});
test("a removed owner listing offers an appeal without an edit action", async ({
  page,
}) => {
  const listing = { ...book, moderation_status: "removed", can_appeal: true };
  await fixtures(page, {
    listings: [listing],
    "listings/12": listing,
    requests: [],
  });
  await page.goto("/");
  await button(page, "My listings").click();
  await expect(page.getByRole("article")).toContainText(/removed/i);
  await button(page, book.title).click();
  await expect(button(page, "Edit listing")).toHaveCount(0);
  await button(page, "Request review").click();
  await page.getByLabel("Reason").fill("The photos show the correct edition.");
  const appeal = page.waitForRequest(api + "listings/12/appeal");
  await button(page, "Submit appeal").click();
  expect((await appeal).postDataJSON()).toEqual({
    reason: "The photos show the correct edition.",
  });
});
test("donor reschedules a paused pickup in Cambodia time even in another time zone", async ({
  page,
}) => {
  await fixtures(page, { requests: [paused] });
  await page.goto("/");
  await button(page, "Requests").click();
  const row = page.getByRole("article");
  await expect(row).toContainText("Room closed");
  await expect(button(page, "Mark collected")).toHaveCount(0);
  await button(page, "Propose pickup").click();
  await page.getByLabel("Pickup location").selectOption("Library");
  await page.getByLabel("Collection times").fill("10 am to noon");
  await page.getByLabel(/deadline/i).fill("2030-11-02T12:00");
  const action = page.waitForRequest(api + "requests/22");
  await button(page, "Send proposal").click();
  expect((await action).postDataJSON()).toEqual({
    action: "propose",
    location: "Library",
    collection_times: "10 am to noon",
    deadline_at: "2030-11-02T05:00:00.000Z",
  });
});
test("recipient reviews the proposed room and time before accepting or cancelling", async ({
  page,
}) => {
  await page.setViewportSize({ width: 320, height: 690 });
  const proposal = {
    location: "Library",
    collection_times: "10 am to noon",
    deadline_at: "2030-11-02T05:00:00Z",
  };
  await fixtures(page, {
    requests: [
      {
        ...paused,
        listing: { ...book, owner: other },
        requester: me,
        can_propose: false,
        can_accept: true,
        proposal,
      },
    ],
  });
  await page.goto("/");
  await button(page, "Requests").click();
  const row = page.getByRole("article");
  await expect(row).toContainText("Library");
  await expect(row).toContainText("12:00 PM");
  await expect(row).toContainText("Cambodia time");
  await expect(button(page, "Cancel request")).toBeVisible();
  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(
    320,
  );
  const action = page.waitForRequest(api + "requests/22");
  await button(page, "Accept pickup").click();
  expect((await action).postDataJSON()).toEqual({ action: "accept", proposal });
});

test("closed conversations retain history, reporting, status and block controls", async ({
  page,
}) => {
  await page.setViewportSize({ width: 375, height: 812 });
  const chat = {
    id: 42,
    listing_id: 12,
    title: book.title,
    other,
    last_message: "See you Friday",
    updated_at: created_at,
    status: "sold",
    can_message: false,
    blocked_by_me: false,
  };
  await fixtures(page, {
    conversations: [chat],
    "conversations/42/messages": [
      { id: 100, sender_id: 11, body: chat.last_message, created_at },
    ],
  });
  await page.goto("/");
  await button(page, "Messages").click();
  await page.getByLabel("Conversations").getByRole("button").click();
  await expect(page.getByRole("log")).toContainText("See you Friday");
  await expect(page.getByText("sold", { exact: true })).toBeVisible();
  await expect(button(page, "Send message")).toHaveCount(0);
  await expect(button(page, "Report member")).toBeVisible();
  const block = page.waitForRequest(api + "blocks/11");
  await button(page, "Block member").click();
  expect((await block).method()).toBe("PUT");
});
test("no demo sign-in appears when verification is unavailable", async ({
  page,
}) => {
  await fixtures(page, {
    session: { user: null, demo: false, category_suggestions: false },
  });
  await page.goto("/login");
  await expect(button(page, "Try again")).toBeVisible();
  await expect(page.getByRole("button", { name: "Student" })).toHaveCount(0);
});
test("a removal notice opens the owner's appeal instead of donation requests", async ({
  page,
}) => {
  const listing = { ...book, moderation_status: "removed", can_appeal: true };
  await fixtures(page, {
    listings: [listing],
    "listings/12": listing,
    requests: [],
    notifications: [
      {
        id: 8,
        action: "mine",
        body: "Your item was removed",
        listing_id: 12,
        conversation_id: null,
        read_at: null,
        created_at,
      },
    ],
  });
  await page.goto("/home");
  await page.getByRole("button", { name: /Notifications/ }).click();
  await page.getByText("Your item was removed").click();
  await expect(button(page, "Request review")).toBeVisible();
});
test("contact identifiers in Khmer or English cannot be submitted for a suggestion", async ({
  page,
}) => {
  await fixtures(page);
  await page.goto("/home");
  await button(page, "Post item").click();
  await button(page, "Suggest category").click();
  for (const input of [
    "NU-12345",
    "ទូរស័ព្ទ ០១២៣៤",
    "demo-student",
    "campus.edu",
  ]) {
    await page.getByLabel("Text to review").fill(input);
    await expect(button(page, "Get suggestion")).toBeDisabled();
  }
});
test("approved pickup uses the agreed room even after the listing changes", async ({
  page,
}) => {
  const listing = { ...book, owner: other };
  await fixtures(page, {
    listings: [listing],
    "listings/12": listing,
    conversations: [],
    requests: [
      {
        ...paused,
        status: "approved",
        requester: me,
        listing,
        location: "Library",
        pause_reason: null,
        can_propose: false,
        deadline_at: "2030-11-02T05:00:00Z",
      },
    ],
  });
  await page.goto("/home");
  await button(page, listing.title).click();
  await expect(page.getByRole("dialog")).toContainText("Library");
  await expect(page.getByRole("dialog")).not.toContainText("DCS Room");
});
test("rejoining the private channel checks membership and fetches missed messages and notices", async ({
  page,
}) => {
  const chat = {
    id: 42,
    listing_id: 12,
    title: book.title,
    other,
    last_message: "See you Friday",
    updated_at: created_at,
    status: "available",
    can_message: true,
    blocked_by_me: false,
  };
  const messages = [
    { id: 100, sender_id: 11, body: chat.last_message, created_at },
  ];
  const notifications: unknown[] = [];
  await fixtures(page, {
    conversations: [chat],
    "conversations/42/messages": messages,
    notifications,
  });
  await page.route(api + "broadcasting/auth", (route) =>
    route.fulfill({ json: { auth: "local:fixture" } }),
  );
  let joins = 0;
  let disconnect: (() => void) | undefined;
  await page.routeWebSocket("ws://127.0.0.1:8080/**", (ws) => {
    ws.send(
      JSON.stringify({
        event: "pusher:connection_established",
        data: JSON.stringify({ socket_id: "3.4", activity_timeout: 120 }),
      }),
    );
    ws.onMessage((raw) => {
      const frame = JSON.parse(String(raw));
      if (frame.event === "pusher:subscribe") {
        joins++;
        disconnect = () => void ws.close({ code: 4201 });
        ws.send(
          JSON.stringify({
            event: "pusher_internal:subscription_succeeded",
            channel: frame.data.channel,
            data: "{}",
          }),
        );
      }
    });
  });
  await page.goto("/home#messages/42");
  await expect(page.getByRole("log")).toContainText("See you Friday");
  await expect.poll(() => joins).toBe(1);
  const renewed = page.waitForRequest(api + "session", { timeout: 5000 });
  disconnect!();
  messages.push({ id: 101, sender_id: 11, body: "At the library", created_at });
  notifications.push({
    id: 77,
    body: "New message",
    created_at,
    read_at: null,
    conversation_id: 42,
    listing_id: 12,
    action: null,
  });
  await expect.poll(() => joins).toBe(2);
  await renewed;
  await expect(page.getByRole("log")).toContainText("At the library");
  await expect(
    page.getByRole("button", { name: "Notifications, 1 unread" }),
  ).toBeVisible();
});
test("reports submit the member’s details without copying chat history", async ({
  page,
}) => {
  const listing = { ...book, owner: other };
  await fixtures(page, {
    listings: [listing],
    "listings/12": listing,
    requests: [],
    conversations: [],
  });
  await page.goto("/home");
  await button(page, listing.title).click();
  await button(page, "Report").click();
  await page.getByLabel("Reason").fill("Wrong item");
  await page
    .getByLabel(/Additional details/)
    .fill("Cover shows a different edition");
  const report = page.waitForRequest(api + "reports");
  await button(page, "Submit report").click();
  expect((await report).postDataJSON()).toEqual({
    target_type: "listing",
    target_id: 12,
    reason: "Wrong item",
    details: "Cover shows a different edition",
  });
});

test("editing a listing with a closed pickup room requires an explicit replacement", async ({
  page,
}) => {
  await fixtures(page, {
    listings: [book],
    "listings/12": book,
    requests: [],
    options: {
      ...options,
      location_instructions: { Library: "Meet at the east entrance." },
    },
  });
  await page.goto("/home");
  await button(page, "My listings").click();
  await button(page, book.title).click();
  await button(page, "Edit listing").click();
  const room = page.getByRole("combobox", { name: "Pickup location" });
  await expect(room).toHaveValue("");
  await room.selectOption("Library");
  await expect(page.getByText("Meet at the east entrance.")).toBeVisible();
});

test("the marketplace uses a still campus photo and respects motion preferences and keyboard filters", async ({
  page,
}) => {
  await fixtures(page, { listings: [book] });
  await page.emulateMedia({ reducedMotion: "no-preference" });
  await page.goto("/home");
  const banner = page.locator(".browse-heading");
  await expect(banner).toContainText("Norton University");
  await expect(banner.getByRole("heading")).toHaveText("Campus Marketplace");
  await expect(banner.locator("video")).toHaveCount(0);
  const campus = banner.locator("img");
  await expect(campus).toHaveAttribute("src", /\/norton\/building\.jpg$/);
  await expect(campus).toBeVisible();
  await expect
    .poll(() => campus.evaluate((img: HTMLImageElement) => img.naturalWidth))
    .toBeGreaterThan(0);
  await expect(page.getByRole("article")).not.toHaveCSS(
    "animation-name",
    "none",
  );
  const types = page.getByRole("group", { name: "Listing type" });
  const free = types.getByRole("button", { name: "Free" });
  await free.press("Enter");
  await expect(free).toHaveAttribute("aria-pressed", "true");
  await page.emulateMedia({ reducedMotion: "reduce" });
  await expect(page.getByRole("article")).toHaveCSS("animation-name", "none");
  const all = types.getByRole("button", { name: "All items" });
  await all.press("Space");
  await expect(all).toHaveAttribute("aria-pressed", "true");
  await expect(free).toHaveAttribute("aria-pressed", "false");
  await expect(page.getByRole("article")).toContainText(book.title);
});

for (const [label, name, department] of [
  ["Student", "Dara Sok", "Architecture"],
  ["Lecturer", "Mony Keo", "Software Development"],
  ["Staff", "Nita Sok", "Student Affairs"],
]) {
  const role = label.toLowerCase();
  test(`${role} uses the shared marketplace with a personal role badge and independent permissions`, async ({
    page,
  }) => {
    const user = {
      ...me,
      role,
      name,
      department,
      panel_access: false,
      ...(role === "student" && { study_year: 3, major: department }),
    };
    await fixtures(page, {
      session: { ...session, user },
      listings: [{ ...book, owner: user }],
    });
    await page.goto("/home");
    const banner = page.locator(".browse-heading");
    await expect(banner.getByRole("heading")).toHaveText("Campus Marketplace");
    await expect(banner.locator("img")).toHaveAttribute(
      "src",
      "/norton/building.jpg",
    );
    await expect(banner).not.toContainText(user.name);
    await expect(button(page, "Donate books")).toHaveCount(0);
    await expect(button(page, "Books").locator(".category-art")).toBeVisible();
    const trigger = page.getByRole("button", { name: /Account menu/ });
    const listing = page.getByRole("article").locator("header");
    const detail = role === "student" ? "Year 3 · Architecture" : department;
    for (const card of [trigger, listing]) {
      await expect(card.getByText(label, { exact: true })).toBeVisible();
      await expect(
        card.getByText(label, { exact: true }).locator("svg"),
      ).toBeVisible();
    }
    await expect(listing).toContainText(detail);
    await button(page, "Post item").click();
    const dialog = page.getByRole("dialog");
    await expect(dialog.getByLabel("Price")).toBeVisible();
    await expect(dialog.getByLabel("Category")).toHaveValue("");
    await button(page, "Donate").click();
    await expect(dialog.getByLabel("Total quantity")).toHaveValue("1");
    await page.keyboard.press("Escape");
    await trigger.click();
    const menu = page.getByRole("menu");
    await expect(menu).toContainText(user.name);
    await expect(menu.getByText(label, { exact: true })).toBeVisible();
    await expect(menu).toContainText(detail);
    const management = page.getByRole("menuitem", {
      name: "Management System",
    });
    await expect(management).toHaveCount(0);
    user.panel_access = true;
    await page.reload();
    await trigger.click();
    await expect(management).toBeVisible();
    await expect(menu.getByText(label, { exact: true })).toBeVisible();
  });

  test(`${role} badge fits long profiles and missing details on a narrow phone`, async ({
    page,
  }) => {
    await page.setViewportSize({ width: 320, height: 720 });
    const user = {
      ...me,
      role,
      name: "ចាន់ សុភ័ក្ត្រ",
      department: "Computer Science and Information Technology",
      major: "Computer Science and Information Technology",
    };
    await fixtures(page, { session: { ...session, user }, listings: [book] });
    await page.goto("/home");
    const trigger = page.getByRole("button", { name: /Account menu/ });
    const menu = page.getByRole("menu");
    await expect(trigger.getByText(label, { exact: true })).toBeVisible();
    await trigger.click();
    await expect(menu).toContainText(user.name);
    await expect(menu).toContainText(user.department);
    expect(
      await page.evaluate(() => document.documentElement.scrollWidth),
    ).toBe(320);
    user.department = user.major = "";
    await page.reload();
    await trigger.click();
    await expect(menu.getByText(label, { exact: true })).toBeVisible();
    await expect(menu).not.toContainText(/undefined|null|Computer Science/);
  });
}

test("listing controls keep the result count and touch targets visible across screen sizes", async ({
  page,
}) => {
  await fixtures(page, { listings: [book] });
  await page.goto("/home");
  const controls = page.getByRole("region", { name: "Listing controls" });
  const status = controls.getByRole("status");
  await expect(status.getByRole("heading")).toHaveText("Latest listings");
  await expect(status).toContainText("1 listing");
  for (const width of [1440, 1024, 768, 390, 320]) {
    await page.setViewportSize({ width, height: 800 });
    const bounds = await controls.evaluate((bar) => ({
      width: bar.clientWidth,
      scroll: bar.scrollWidth,
      title: bar.querySelector("h2")!.getBoundingClientRect().height,
      count: bar
        .querySelector('[role="status"] > span')!
        .getBoundingClientRect().height,
      targets: Array.from(bar.querySelectorAll("button,select"), (el) => {
        const { width, height } = el.getBoundingClientRect();
        return Math.min(width, height);
      }),
    }));
    expect(bounds.scroll).toBe(bounds.width);
    expect(Math.min(bounds.title, bounds.count)).toBeGreaterThan(15);
    expect(bounds.targets).toHaveLength(7);
    expect(Math.min(...bounds.targets)).toBeGreaterThanOrEqual(44);
  }
  await button(page, "Free").click();
  await expect(button(page, "Free")).toHaveAttribute("aria-pressed", "true");
  await controls.getByRole("combobox").selectOption("price_desc");
  await expect(page).toHaveURL(/sort=price_desc/);
  await button(page, "Filters").click();
  await page.getByRole("dialog").getByLabel("Condition").selectOption("Good");
  await button(page, "Apply filters").click();
  await expect(button(page, "Filters 1 active")).toBeVisible();
  await button(page, "List view").click();
  await expect(button(page, "List view")).toHaveAttribute(
    "aria-pressed",
    "true",
  );
  await expect(controls.getByRole("combobox")).toHaveValue("price_desc");
  const category = "Equipment and supplies for student clubs and campus events";
  await page.goto("/home?category=" + encodeURIComponent(category));
  await expect(status.getByRole("heading")).toHaveText(category);
  await expect(button(page, category)).toBeVisible();
  expect((await controls.boundingBox())!.height).toBeLessThan(120);
});

test("the poster's name, role and department appear above the product on desktop and mobile", async ({
  page,
}) => {
  const lecturer = {
    ...other,
    name: "Sopheak Lim",
    role: "lecturer",
    department: "Software Development",
  };
  const listing = { ...book, owner: lecturer, photos: ["/campus.webp"] };
  await fixtures(page, {
    listings: [listing, { ...listing, id: 13, owner: other }],
    "listings/12": listing,
  });
  await page.goto("/home");
  const card = page.getByRole("article").filter({ hasText: lecturer.name });
  const header = card.locator("header");
  await expect(header).toContainText(lecturer.name);
  await expect(header.getByText("Lecturer", { exact: true })).toBeVisible();
  await expect(header.getByText(lecturer.department)).toBeVisible();
  const staff = page.getByRole("article").filter({ hasText: other.name });
  await expect(staff.locator("header").getByText("Staff")).toBeVisible();
  await expect(staff.locator("header")).toContainText(other.department);
  for (const width of [1280, 1024, 390, 320]) {
    await page.setViewportSize({ width, height: 800 });
    const poster = await header.boundingBox();
    const photo = await card.getByRole("img").boundingBox();
    const price = await card.getByText("Free", { exact: true }).boundingBox();
    expect(poster!.y + poster!.height).toBeLessThanOrEqual(photo!.y + 1);
    expect(photo!.y + photo!.height).toBeLessThanOrEqual(price!.y + 1);
    await card.getByRole("button", { name: /Save/ }).click({ trial: true });
    expect(
      await page.evaluate(() => document.documentElement.scrollWidth),
    ).toBe(width);
  }
  await card.getByRole("button", { name: book.title, exact: true }).click();
  const dialog = page.getByRole("dialog");
  await expect(dialog.getByText("Lecturer", { exact: true })).toBeVisible();
  await expect(dialog.getByText(lecturer.department)).toBeVisible();
});

test("a student without a supplied year or major has a readable fallback on narrow screens", async ({
  page,
}) => {
  await page.setViewportSize({ width: 320, height: 740 });
  await fixtures(page, {
    listings: [
      {
        ...book,
        owner: {
          ...me,
          name: "Long Student Name",
          department: "Unknown",
          major: null,
          study_year: null,
        },
      },
    ],
  });
  await page.goto("/home");
  const card = page.getByRole("article");
  await expect(card).toContainText("Long Student Name");
  await expect(card.getByText("Student", { exact: true })).toHaveCount(1);
  await expect(
    card.locator("header").getByText("Student", { exact: true }),
  ).toBeVisible();
  await expect(card).not.toContainText(/Year|null|undefined|Unknown/);
  expect(
    await page.evaluate(() => document.documentElement.scrollWidth),
  ).toEqual(320);
});

test("a long major fits the card and active filter on a phone without a study year", async ({
  page,
}) => {
  await page.setViewportSize({ width: 320, height: 740 });
  const major = "ComputerScienceAndInformationTechnology";
  await fixtures(page, {
    listings: [{ ...book, owner: { ...me, major, study_year: null } }],
    options: { ...options, majors: [major], study_years: [] },
  });
  await page.goto("/home");
  await expect(page.getByRole("article")).toContainText(major);
  await button(page, "Filters").click();
  const dialog = page.getByRole("dialog");
  await dialog.getByRole("button", { name: "Choose major" }).click();
  await page.getByRole("option", { name: major, exact: true }).click();
  await button(page, "Apply filters").click();
  await expect(button(page, major)).toBeVisible();
  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(
    320,
  );
});

test("mobile major search handles similar names, no matches, cancel and keyboard selection", async ({
  page,
}) => {
  await page.setViewportSize({ width: 320, height: 680 });
  await fixtures(page, {
    listings: [book],
    options: {
      ...options,
      majors: [
        "Computer Science",
        "Data Science and Engineering",
        "A new major",
      ],
    },
  });
  await page.goto("/home");
  const trigger = page.getByRole("button", { name: "Filter by major" });
  await expect(trigger).toBeVisible({ timeout: 3000 });
  await trigger.click();
  const input = page.getByRole("combobox", { name: "Search majors" });
  await input.fill("zzzzz");
  await expect(page.getByText("No matching majors")).toBeVisible();
  await input.fill("science");
  const choices = page.getByRole("option");
  await expect(choices).toHaveCount(2);
  await input.press("ArrowDown");
  await input.press("Enter");
  await expect(
    page.getByRole("button", {
      name: "Data Science and Engineering",
      exact: true,
    }),
  ).toBeVisible();
  await trigger.click();
  await input.fill("new");
  await expect(page.getByRole("option", { name: "A new major" })).toBeVisible();
  await input.press("Escape");
  await expect(
    page.getByRole("button", {
      name: "Data Science and Engineering",
      exact: true,
    }),
  ).toBeVisible();
  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(
    320,
  );
});

test("exact shortcuts avoid unrelated majors with listings", async ({
  page,
}) => {
  await fixtures(page, {
    listings: [book],
    options: {
      ...options,
      major_directory: [
        { name: "Electronics", aliases: [], available: true },
        { name: "Computer Science", aliases: ["CS"], available: false },
      ],
    },
  });
  await page.goto("/home");
  await page.getByRole("button", { name: "Filter by major" }).click();
  const input = page.getByRole("combobox", { name: "Search majors" });
  await input.fill("cs");
  await expect(page.getByRole("option")).toHaveCount(1, { timeout: 1200 });
  await input.press("Enter");
  await expect(
    page.getByRole("button", { name: "Computer Science", exact: true }),
  ).toBeVisible();
});

test("category shortcuts, view preferences and photo controls work on small screens", async ({
  page,
}) => {
  const item = { ...book, photos: ["/campus.webp", "/norton/building.jpg"] };
  await fixtures(page, {
    listings: [item],
    "listings/12": item,
    options: {
      ...options,
      categories: [
        "Electronics",
        "Books",
        "Bags",
        "Furniture",
        "Sports",
        "Clothing",
        "Other",
        "School supplies",
      ],
    },
  });
  await page.setViewportSize({ width: 320, height: 740 });
  await page.goto("/home?sort=major&study_year=3");
  const shortcuts = page.getByRole("group", { name: "Browse by category" });
  const books = shortcuts.getByRole("button", { name: "Books", exact: true });
  await books.click();
  await expect(books).toHaveAttribute("aria-pressed", "true");
  expect(Object.fromEntries(new URL(page.url()).searchParams)).toMatchObject({
    sort: "major",
    category: "Books",
    study_year: "3",
  });
  await button(page, "More categories").click();
  await page
    .getByRole("dialog")
    .getByRole("button", { name: "School supplies" })
    .click();
  await expect(page).toHaveURL(/category=School\+supplies/);
  await shortcuts.getByRole("button", { name: "All categories" }).click();
  await expect(page).not.toHaveURL(/category=/);
  await button(page, "List view").click();
  await page.reload();
  await expect(button(page, "List view")).toHaveAttribute(
    "aria-pressed",
    "true",
  );
  const card = page.getByRole("article");
  await expect(card.getByText("View", { exact: true })).toBeVisible();
  const photo = await card.locator(".photo").boundingBox();
  await page.mouse.click(photo!.x + 20, photo!.y + 50);
  await button(page, "Enlarge photo").click();
  await button(page, "Zoom in").click();
  const preview = page.getByRole("region", { name: "Photo preview" });
  expect(
    await preview.evaluate((el) => el.scrollWidth / el.clientWidth),
  ).toBeCloseTo(2, 1);
  await button(page, "Next photo").click();
  await expect(button(page, "Zoom in")).toBeVisible();
  const viewer = page.getByRole("dialog", { name: "Product photos" });
  await expect(viewer.getByRole("img")).toHaveAttribute(
    "src",
    /\/norton\/building\.jpg$/,
  );
  await page.keyboard.press("ArrowLeft");
  await expect(viewer.getByRole("img")).toHaveAttribute(
    "src",
    /\/campus\.webp$/,
  );
  await page.keyboard.press("Escape");
  await expect(button(page, "Enlarge photo")).toBeVisible();
  await page.keyboard.press("Escape");
  await button(page, "Grid view").click();
  await expect(button(page, "Grid view")).toHaveAttribute(
    "aria-pressed",
    "true",
  );
  await button(page, "Clear all").click();
  await expect(page).toHaveURL(/home\?sort=major/);
  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(
    320,
  );
});
