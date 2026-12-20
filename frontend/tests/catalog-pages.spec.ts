import { test, expect } from "@playwright/test";

test("Browse loads another page on demand, handles a retry and resets after filtering", async ({
  page,
}) => {
  const viewer = {
    id: 5,
    name: "Student A",
    role: "student",
    department: "Architecture",
    study_year: 3,
    major: "Architecture",
    panel_access: false,
  };
  const record = (id: number) => ({
    id,
    owner: viewer,
    category: "Books",
    status: "available",
    moderation_status: "visible",
    title: "Book " + id,
    location: "Library",
    price: id,
    type: "sale",
    photos: [],
    condition: "Good",
  });
  let second = 0;
  let reads = 0;
  await page.route("http://127.0.0.1:8000/api/**", (route) => {
    const url = new URL(route.request().url());
    switch (url.pathname) {
      case "/api/session":
        return route.fulfill({ json: { user: viewer, demo: true } });
      case "/api/options":
        return route.fulfill({
          json: {
            categories: ["Books"],
            majors: ["Architecture"],
            study_years: [3],
          },
        });
      case "/api/notifications":
        return route.fulfill({ json: [] });
      case "/api/listings/1/favorite":
        return route.fulfill({ status: 204 });
      case "/api/listings":
        reads++;
        if (url.searchParams.has("category"))
          return route.fulfill({ json: [record(5)] });
        if (url.searchParams.get("page") === "2") {
          second++;
          if (second === 1) return route.fulfill({ status: 503, json: {} });
          return route.fulfill({
            json: [record(2), record(1)],
            headers: {
              "Access-Control-Expose-Headers": "X-Has-More",
              "X-Has-More": "0",
            },
          });
        }
        return route.fulfill({
          json: [record(3), record(2)],
          headers: {
            "Access-Control-Expose-Headers": "X-Has-More",
            "X-Has-More": "1",
          },
        });
      default:
        return route.fulfill({ status: 403, json: {} });
    }
  });
  await page.goto("/home");
  const cards = page.getByRole("article");
  await expect(cards).toHaveCount(2);
  expect(second).toBe(0);
  await page
    .getByRole("button", { name: "Load more listings" })
    .click({ timeout: 3000 });
  await expect(page.getByRole("heading", { name: "Book 3" })).toBeVisible();
  await page.getByRole("button", { name: "Retry loading listings" }).click();
  await expect(cards).toHaveCount(3);
  await expect(cards.last()).toContainText("Book 1");
  await expect(
    page.getByRole("button", { name: "Load more listings" }),
  ).toHaveCount(0);
  const pageReads = reads;
  await page.getByRole("button", { name: "Save Book 1" }).click();
  await expect(page.getByRole("button", { name: "Unsave Book 1" })).toBeVisible(
    { timeout: 2000 },
  );
  expect(reads).toBe(pageReads);
  await page
    .getByRole("group", { name: "Browse by category" })
    .getByRole("button", { name: "Books", exact: true })
    .click();
  await expect(cards).toHaveCount(1);
  await expect(cards.first()).toContainText("Book 5");
});
