import { expect, test } from "@playwright/test";

test("welcome photos work before sign-in without a video player", async ({
  page,
}) => {
  const requests: string[] = [];
  page.on("request", (request) => requests.push(request.url()));
  await page.goto("/");
  const photo = page.getByRole("img", { name: /Chroy Changvar/ });
  await expect(photo).toBeVisible();
  await photo.evaluate((el: HTMLImageElement) => el.decode());
  const back = page.getByRole("button", { name: "Previous photo" });
  const next = page.getByRole("button", { name: "Next photo" });
  await next.press("Enter");
  await expect(page.getByRole("img", { name: /library/ })).toBeVisible();
  await back.click();
  await back.click();
  await expect(page.getByRole("img", { name: /exhibition/ })).toBeVisible();
  await next.click();
  await expect(photo).toBeVisible();
  expect(requests.some((url) => /youtube|ytimg|\/listings/.test(url))).toBe(
    false,
  );

  await expect(page.getByRole("button", { name: /watch campus/i })).toHaveCount(
    0,
  );
  await expect(page.locator("iframe, video")).toHaveCount(0);
});

test("a narrow screen keeps the gallery and sign-in reachable without motion", async ({
  page,
}) => {
  await page.setViewportSize({ width: 320, height: 680 });
  await page.emulateMedia({ reducedMotion: "reduce" });
  await page.goto("/");
  await page.getByRole("button", { name: "Next photo" }).click();
  const photo = page.getByRole("img", { name: /library/ });
  await expect(photo).toHaveCSS("animation-name", "none");
  await page.evaluate(() => document.fonts.ready);
  const start = page.getByRole("link", { name: "Get started" });
  await expect(start).toBeInViewport({ ratio: 1 });
  expect(
    await start.evaluate((el) => el.getBoundingClientRect().height),
  ).toBeLessThanOrEqual(56);
  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(
    320,
  );
  await start.click();
  await expect(page).toHaveURL("/login");
});
