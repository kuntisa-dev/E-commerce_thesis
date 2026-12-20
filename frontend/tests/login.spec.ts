import { expect, test } from "@playwright/test";

test("the sign-in card sits over one full-page photo without downloading video", async ({
  page,
}) => {
  const videoRequests: string[] = [];
  page.on("request", (request) => {
    if (
      request.resourceType() === "media" ||
      /\.(mp4|webm)(\?|$)/i.test(request.url())
    ) {
      videoRequests.push(request.url());
    }
  });
  await page.setViewportSize({ width: 1440, height: 900 });
  await page.goto("/login");
  await expect(
    page.getByRole("button", { name: /Student Dara Sok/ }),
  ).toBeVisible();
  const photo = page.locator("img");
  await expect(photo).toHaveCount(1);
  await photo.evaluate((el: HTMLImageElement) => el.decode());
  const pixels = await photo.evaluate(async (el: HTMLImageElement) => {
    const bitmap = await createImageBitmap(el);
    const width = bitmap.width;
    bitmap.close();
    return width;
  });
  expect(pixels).toBeGreaterThanOrEqual(1440);
  expect(videoRequests).toEqual([]);
  await expect(page.locator("video, iframe")).toHaveCount(0);
  await expect(page.getByRole("group", { name: "Campus views" })).toHaveCount(
    0,
  );
  expect(await photo.boundingBox()).toEqual({
    x: 0,
    y: 0,
    width: 1440,
    height: 900,
  });
  const card = await page.getByRole("main").boundingBox();
  expect(card!.x).toBeGreaterThanOrEqual(720);
  expect(card!.x + card!.width).toBeLessThan(1440);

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

test("a narrow phone keeps every sign-in option in view over the photo", async ({
  page,
}) => {
  await page.setViewportSize({ width: 320, height: 680 });
  await page.emulateMedia({ reducedMotion: "reduce" });
  await page.goto("/login");
  await page.evaluate(() => document.fonts.ready);
  for (const name of ["Student", "Lecturer", "Staff", "Administrator"]) {
    const option = page.getByRole("button", { name });
    await expect(option).toBeInViewport({ ratio: 1 });
    await expect(option).toBeEnabled();
  }
  await expect(page.locator("video")).toHaveCount(0);
  expect(await page.locator("img").boundingBox()).toEqual({
    x: 0,
    y: 0,
    width: 320,
    height: 680,
  });
});

for (const [role, name, affiliation] of [
  ["Student", "Dara Sok"],
  ["Lecturer", "Sopheak Lim", "Lecturer"],
  ["Staff", "Malis Chan", "Staff"],
  ["Administrator", "Rina Kim", "Staff"],
]) {
  test(`the ${role} option opens the correct account`, async ({ page }) => {
    await page.goto("/login");
    await page.getByRole("button", { name: `${role} ${name}` }).click();
    await expect(page).toHaveURL("/home");
    await expect(
      page.getByRole("button", {
        name: affiliation
          ? `${name}, ${affiliation}, Account menu`
          : `Account menu for ${name}`,
      }),
    ).toBeVisible();
  });
}
