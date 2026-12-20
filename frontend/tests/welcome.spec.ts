import { expect, test } from "@playwright/test";

test("welcome photos work before sign-in and the film only loads on request", async ({
  page,
}) => {
  const requests: string[] = [];
  page.on("request", (request) => requests.push(request.url()));
  await page.route("https://www.youtube-nocookie.com/**", (route) =>
    route.fulfill({ contentType: "text/html", body: "<p>Player</p>" }),
  );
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

  const play = page.getByRole("button", { name: "Watch campus film" });
  await play.click();
  const dialog = page.getByRole("dialog");
  const frame = dialog.locator("iframe");
  await expect(frame).toHaveAttribute(
    "src",
    /^https:\/\/www\.youtube-nocookie\.com\/embed\/jGwdi4lNcvo\?/,
  );
  await expect(
    dialog.getByRole("link", { name: "Open on YouTube" }),
  ).toHaveAttribute("href", "https://www.youtube.com/watch?v=jGwdi4lNcvo");
  await page.keyboard.press("Escape");
  await expect(page.locator("iframe")).toHaveCount(0);
  await expect(play).toBeFocused();
});

test("a narrow screen keeps the gallery, film and sign-in reachable without motion", async ({
  page,
}) => {
  await page.setViewportSize({ width: 320, height: 680 });
  await page.emulateMedia({ reducedMotion: "reduce" });
  await page.goto("/");
  await page.getByRole("button", { name: "Next photo" }).click();
  const photo = page.getByRole("img", { name: /library/ });
  await expect(photo).toHaveCSS("animation-name", "none");
  await page.evaluate(() => document.fonts.ready);
  const play = page.getByRole("button", { name: "Watch campus film" });
  const start = page.getByRole("link", { name: "Get started" });
  for (const action of [start, play]) {
    await expect(action).toBeInViewport({ ratio: 1 });
    expect(
      await action.evaluate((el) => el.getBoundingClientRect().height),
    ).toBeLessThanOrEqual(56);
  }
  expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(
    320,
  );
  await start.click();
  await expect(page).toHaveURL("/login");
});
