import { test, expect, Page } from "@playwright/test";
import path from "node:path";

async function login(page: Page, role = "Student") {
  await page.goto("/");
  await page.getByRole("link", { name: "Sign in", exact: true }).click();
  await expect(page).toHaveURL("/login");
  await page.getByRole("button", { name: role }).click();
  await expect(page).toHaveURL("/home");
  await expect(page.getByRole("searchbox")).toBeVisible();
  await page.reload();
  await expect(page.getByRole("searchbox")).toBeVisible();
}
async function logout(page: Page) {
  await page.getByRole("button", { name: "Account menu" }).click();
  await page.getByText("Sign out", { exact: true }).click();
  await expect(page.getByRole("searchbox")).toHaveCount(0);
  await expect(page).toHaveURL("/login");
  await expect(page.getByRole("button", { name: "Student" })).toBeVisible();
}
test("visitor can read the introduction without loading listings", async ({
  page,
}) => {
  const requests: string[] = [];
  page.on("request", (r) => requests.push(r.url()));
  await page.goto("/");
  await expect(page.getByRole("heading", { level: 1 })).toContainText(
    /campus/i,
  );
  await expect(
    page.getByRole("heading", { name: /how it works/i }),
  ).toBeAttached();
  expect(requests.some((u) => u.includes("/api/listings"))).toBe(false);
  await page.getByRole("link", { name: "Sign in", exact: true }).click();
  await expect(page).toHaveURL("/login");
  await expect(page.getByRole("button", { name: "Student" })).toBeVisible();
  await page.goto("/home");
  await expect(page).toHaveURL("/login");
  expect(requests.some((u) => u.includes("/api/listings"))).toBe(false);
});
test("a student can find and save a laptop, contact the owner and reopen the chat after signing in again", async ({
  page,
}) => {
  await login(page);
  await page.getByRole("searchbox").fill("laptop");
  const laptop = page
    .getByRole("article")
    .filter({ hasText: /laptop/i })
    .first();
  await expect(laptop).toContainText("$450");
  const photo = await laptop.locator("img").getAttribute("src");
  expect(photo).toBeTruthy();
  const save = laptop.getByRole("button", { name: /save/i });
  if ((await save.getAttribute("aria-pressed")) === "true") {
    await save.click();
    await expect(save).toHaveAttribute("aria-pressed", "false");
  }
  await save.click();
  await expect(save).toHaveAttribute("aria-pressed", "true");
  await laptop.getByRole("heading").click();
  await page.getByRole("button", { name: "Message seller" }).click();
  const message = "Can I pick it up after class? " + Date.now();
  await page.getByPlaceholder("Write a message…").fill(message);
  await page.getByRole("button", { name: "Send message" }).click();
  await expect(page.getByText(message, { exact: true }).last()).toBeVisible();
  await logout(page);
  expect(
    (await page.request.get(new URL(photo!, page.url()).href)).status(),
  ).toBe(401);
  await login(page);
  await page.getByRole("button", { name: "Messages", exact: true }).click();
  await expect(page.getByText(message, { exact: true }).last()).toBeVisible();
});
test("a mobile member can publish a photographed donation then withdraw it", async ({
  page,
}) => {
  await page.setViewportSize({ width: 375, height: 812 });
  await login(page, "Staff");
  await page.getByRole("button", { name: "Post item" }).click();
  const title = "Campus notebook " + Date.now();
  const dialog = page.getByRole("dialog");
  await dialog.getByRole("button", { name: "Donate", exact: true }).click();
  await dialog.getByLabel("Title", { exact: true }).fill(title);
  await dialog
    .getByRole("combobox", { name: "Category", exact: true })
    .selectOption({ label: "Books" });
  await dialog
    .getByRole("combobox", { name: "Condition", exact: true })
    .selectOption({ label: "Good" });
  await dialog
    .getByLabel("Description")
    .fill("Unused lined paper in a spiral binding.");
  await dialog
    .getByRole("combobox", { name: "Pickup location" })
    .selectOption({ label: "Library" });
  await dialog.getByLabel("Collection times").fill("Monday at noon");
  await dialog.getByLabel("Pickup instructions").fill("Meet near the door");
  await dialog
    .locator("input[type=file]")
    .setInputFiles(path.resolve("../demo-media/books.webp"));
  await dialog.getByRole("button", { name: "Publish listing" }).click();
  await expect(page.getByRole("heading", { name: title })).toBeVisible();
  await page.getByRole("heading", { name: title }).click();
  await dialog.getByRole("button", { name: "Withdraw listing" }).click();
  await dialog.getByRole("button", { name: "Confirm withdrawal" }).click();
  await page.getByRole("button", { name: "Browse", exact: true }).click();
  await expect(page.getByRole("heading", { name: title })).toHaveCount(0);
  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(
    375,
  );
});
test("a donor can approve a book request and the requester can release it", async ({
  page,
  browser,
}) => {
  await login(page);
  await page.getByRole("searchbox").fill("Python");
  await page
    .getByRole("heading", { name: /Python/i })
    .first()
    .click();
  const detail = page.getByRole("dialog");
  await detail.getByRole("button", { name: "Request item" }).click();
  await expect(
    detail.getByText("Request pending", { exact: true }),
  ).toBeVisible();
  const donor = await browser.newPage({ baseURL: "http://127.0.0.1:3000" });
  try {
    await login(donor, "Staff");
    await donor.getByRole("button", { name: "Requests", exact: true }).click();
    const request = donor
      .getByRole("article")
      .filter({ hasText: /Python/ })
      .filter({ hasText: /pending/i })
      .first();
    await request.getByRole("button", { name: "Approve" }).click();
    await donor.getByRole("button", { name: "Confirm pickup" }).click();
    await expect(
      donor.getByText("Approved", { exact: true }).first(),
    ).toBeVisible();
    await expect(
      detail.getByText("Request approved", { exact: true }),
    ).toBeVisible({ timeout: 15000 });
    await expect(detail).toContainText("2 available");
    await expect(detail).toContainText("Cambodia time");
    await detail.getByRole("button", { name: "Cancel request" }).click();
    await expect(detail).toContainText("3 available");
  } finally {
    await donor.close();
  }
});
