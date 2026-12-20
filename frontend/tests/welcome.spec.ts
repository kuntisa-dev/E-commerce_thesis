import { expect, test } from "@playwright/test";

test("the welcome gallery opens with a controllable silent campus loop", async ({
  page,
}) => {
  const requests: string[] = [];
  page.on("request", (request) => requests.push(request.url()));
  await page.goto("/");
  const photo = page.getByRole("img", { name: /Aerial view of Norton/ });
  await expect(photo).toBeVisible();
  await photo.evaluate((el: HTMLImageElement) => el.decode());
  const video = page.locator(".hero video");
  await expect(video).toHaveJSProperty("muted", true);
  await expect(video).toHaveJSProperty("loop", true);
  await expect(video).toHaveJSProperty("playsInline", true);
  await expect(video).toHaveCSS("opacity", "1");
  await expect
    .poll(() => video.evaluate((el: HTMLVideoElement) => el.currentTime))
    .toBeGreaterThan(0);
  await page.getByRole("button", { name: "Pause aerial view" }).click();
  await expect(video).toHaveJSProperty("paused", true);
  await page.getByRole("button", { name: "Resume aerial view" }).click();
  await expect(video).toHaveJSProperty("paused", false);
  const back = page.getByRole("button", { name: "Previous photo" });
  const next = page.getByRole("button", { name: "Next photo" });
  await next.press("Enter");
  await expect(video).toHaveCount(0);
  await expect(page.getByRole("img", { name: /blue sky/ })).toBeVisible();
  await next.click();
  await expect(page.getByRole("img", { name: /library/ })).toBeVisible();
  await back.click();
  await back.click();
  await back.click();
  await expect(page.getByRole("img", { name: /exhibition/ })).toBeVisible();
  await next.click();
  await expect(photo).toBeVisible();
  await expect(video).toHaveJSProperty("paused", false);
  expect(requests.some((url) => /youtube|ytimg|\/listings/.test(url))).toBe(
    false,
  );

  await expect(page.getByRole("button", { name: /watch campus/i })).toHaveCount(
    0,
  );
  await expect(page.locator("iframe")).toHaveCount(0);
});

test("the aerial view pauses off screen and respects changes to motion preferences", async ({
  page,
}) => {
  await page.setViewportSize({ width: 390, height: 740 });
  await page.goto("/");
  const video = page.locator(".hero video");
  await expect(video).toHaveJSProperty("paused", false);
  await page.locator("footer").scrollIntoViewIfNeeded();
  await expect(video).toHaveJSProperty("paused", true);
  await page.locator("header").scrollIntoViewIfNeeded();
  await expect(video).toHaveJSProperty("paused", false);
  await page.emulateMedia({ reducedMotion: "reduce" });
  await expect(video).toHaveCount(0);
  await expect(
    page.getByRole("img", { name: /Aerial view of Norton/ }),
  ).toBeVisible();
});

test("the first frame stays visible if the video cannot load", async ({
  page,
}) => {
  await page.route("**/norton/aerial.mp4", (route) => route.abort());
  const failure = page.waitForEvent("requestfailed", (request) =>
    request.url().endsWith("/norton/aerial.mp4"),
  );
  await page.goto("/");
  await failure;
  await expect(page.locator(".hero video")).toHaveCount(0);
  await expect(page.getByRole("button", { name: /aerial view/i })).toHaveCount(
    0,
  );
  const photo = page.getByRole("img", { name: /Aerial view of Norton/ });
  await photo.evaluate((el: HTMLImageElement) => el.decode());
  await expect(photo).toBeVisible();
});

test("a narrow screen keeps the gallery and sign-in reachable without motion", async ({
  page,
}) => {
  await page.setViewportSize({ width: 320, height: 680 });
  await page.emulateMedia({ reducedMotion: "reduce" });
  const media: string[] = [];
  page.on("request", (request) => {
    if (request.url().endsWith(".mp4")) media.push(request.url());
  });
  await page.goto("/");
  await expect(
    page.getByRole("img", { name: /Aerial view of Norton/ }),
  ).toBeVisible();
  await expect(page.locator("video")).toHaveCount(0);
  await page.getByRole("button", { name: "Next photo" }).click();
  expect(media).toEqual([]);
  const photo = page.getByRole("img", { name: /blue sky/ });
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
