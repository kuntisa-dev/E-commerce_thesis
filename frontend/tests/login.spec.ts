import { expect, test } from "@playwright/test";

test("login puts the campus gallery left of the demo accounts", async ({
  page,
}) => {
  await page.setViewportSize({ width: 1440, height: 900 });
  await page.goto("/login");
  const student = page.getByRole("button", { name: /Student Dara Sok/ });
  const video = page.locator("video");
  await expect(student).toBeVisible();
  await expect(video).toHaveCSS("opacity", "1");
  await expect(video).toHaveJSProperty("muted", true);
  const media = await video.boundingBox();
  const account = await student.boundingBox();
  expect(media!.x + media!.width).toBeLessThanOrEqual(account!.x);
  expect(account!.x).toBeGreaterThanOrEqual(720);

  await page.getByRole("button", { name: "Pause aerial view" }).press("Enter");
  await expect(video).toHaveJSProperty("paused", true);
  await page.getByRole("button", { name: "Next photo" }).click();
  await expect(page.getByRole("img", { name: /blue sky/ })).toBeVisible();
  await expect(video).toHaveCount(0);
  await page.getByRole("button", { name: "Previous photo" }).click();
  await page.getByRole("button", { name: "Resume aerial view" }).click();
  await expect(video).toHaveJSProperty("paused", false);
  await expect(student).toBeEnabled();
  await page.setViewportSize({ width: 844, height: 390 });
  await expect(
    page.getByRole("button", { name: "Administrator" }),
  ).toBeInViewport({ ratio: 1 });
  await page.getByRole("link", { name: /Back/ }).click();
  await expect(page).toHaveURL("/");
  await expect(page.locator(".hero video")).toHaveCSS("opacity", "1");
  await expect(
    page.getByRole("link", { name: "Sign in", exact: true }),
  ).toBeInViewport({ ratio: 1 });
});

test("on a phone all four accounts fit below the still campus view", async ({
  page,
}) => {
  await page.setViewportSize({ width: 320, height: 680 });
  await page.emulateMedia({ reducedMotion: "reduce" });
  await page.goto("/login");
  const photo = page.getByRole("img", { name: /Aerial view of Norton/ });
  await expect(photo).toBeVisible();
  await expect(page.locator("video")).toHaveCount(0);
  await page.evaluate(() => document.fonts.ready);
  for (const name of ["Student", "Lecturer", "Staff", "Administrator"]) {
    const option = page.getByRole("button", { name });
    await expect(option).toBeInViewport({ ratio: 1 });
    await expect(option).toBeEnabled();
  }
  const media = await photo.boundingBox();
  const first = await page
    .getByRole("button", { name: "Student" })
    .boundingBox();
  expect(media!.y + media!.height).toBeLessThanOrEqual(first!.y);
});

for (const [role, name] of [
  ["Student", "Dara Sok"],
  ["Lecturer", "Sopheak Lim"],
  ["Staff", "Malis Chan"],
  ["Administrator", "Rina Kim"],
]) {
  test(`the ${role} option opens the correct account`, async ({ page }) => {
    await page.goto("/login");
    await page.getByRole("button", { name: `${role} ${name}` }).click();
    await expect(page).toHaveURL("/home");
    await expect(
      page.getByRole("button", { name: `Account menu for ${name}` }),
    ).toBeVisible();
  });
}
