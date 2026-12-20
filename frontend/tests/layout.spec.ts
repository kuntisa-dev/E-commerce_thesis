import { test, expect, type Page } from "@playwright/test";
import AxeBuilder from "@axe-core/playwright";

async function widthChecks(page: Page) {
  for (const [width, height] of [
    [320, 690],
    [375, 812],
    [768, 1024],
    [844, 390],
    [1024, 768],
    [1440, 900],
  ]) {
    await page.setViewportSize({ width, height });
    await page.evaluate(() => document.fonts.ready);
    const result = await page.evaluate(() => ({
      width: document.documentElement.scrollWidth,
      clipped: [
        ...document.querySelectorAll("header button,nav a,nav button,h1"),
      ]
        .filter((n) => n.getBoundingClientRect().right > window.innerWidth + 1)
        .map((n) => n.textContent),
    }));
    expect.soft(result).toEqual({ width, clipped: [] });
  }
}
async function accessibility(page: Page) {
  const scan = await new AxeBuilder({ page })
    .withTags(["wcag2a", "wcag2aa", "wcag21a", "wcag21aa"])
    .analyze();
  expect
    .soft(
      scan.violations.map((v) => [
        v.id,
        v.nodes.map((n) => n.target),
        v.nodes[0].failureSummary,
      ]),
    )
    .toEqual([]);
}
test("public and signed-in screens fit phone through desktop and expose accessible controls", async ({
  page,
}) => {
  await page.emulateMedia({ reducedMotion: "reduce" });
  await page.goto("/");
  await widthChecks(page);
  await accessibility(page);
  await page.getByText("Get started").click();
  await expect(page).toHaveURL("/login");
  await page.getByRole("button", { name: "Student" }).waitFor();
  await widthChecks(page);
  await accessibility(page);
  await page.getByRole("button", { name: "Student" }).click();
  await page.getByRole("heading", { name: /silver laptop/i }).waitFor();
  await widthChecks(page);
  await accessibility(page);
  await page.getByRole("button", { name: "Filter by major" }).click();
  await page.getByRole("combobox", { name: "Search majors" }).waitFor();
  await widthChecks(page);
  await accessibility(page);
  await page.keyboard.press("Escape");
  await page.getByRole("button", { name: "Post item" }).click();
  await page.getByRole("combobox", { name: "Category" }).waitFor();
  await accessibility(page);
});

for (const role of ["Student", "Lecturer", "Staff"]) {
  test(`${role} profile badge and account menu fit desktop and phone and have accessible labels`, async ({
    page,
  }) => {
    await page.emulateMedia({ reducedMotion: "reduce" });
    await page.goto("/login");
    await page.getByRole("button", { name: role }).click();
    await page.getByRole("heading", { name: "Campus Marketplace" }).waitFor();
    const account = page.getByRole("button", { name: /Account menu/ });
    await widthChecks(page);
    await accessibility(page);
    await page.setViewportSize({ width: 320, height: 740 });
    await expect(account.getByText(role, { exact: true })).toBeVisible();
    await accessibility(page);
    await account.click();
    await expect(
      page.getByRole("menu").getByText(role, { exact: true }),
    ).toBeVisible();
    await accessibility(page);
  });
}
