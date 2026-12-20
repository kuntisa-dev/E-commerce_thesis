import { expect, test, type Page } from "@playwright/test";

test.use({
  launchOptions: {
    args: [
      "--use-fake-device-for-media-stream",
      "--use-fake-ui-for-media-stream",
    ],
  },
});

const button = (page: Page, name: string) =>
  page.getByRole("button", { name, exact: true });

async function signIn(page: Page, role: string) {
  await page.goto("/login");
  await page.getByRole("button", { name: role }).click();
  await expect(page.getByRole("searchbox")).toBeVisible();
}

async function openComposer(page: Page) {
  await signIn(page, "Student");
  await page.getByRole("searchbox").fill("laptop");
  await page.getByRole("heading", { name: /silver laptop/i }).click();
  await button(page, "Message seller").click();
  await expect(button(page, "Record voice message")).toBeVisible();
}

async function record(page: Page) {
  await button(page, "Record voice message").click();
  await expect(
    page
      .getByRole("group", { name: "Voice recorder" })
      .getByText("0:01", { exact: true }),
  ).toBeVisible();
  await button(page, "Stop recording").click();
  await expect(button(page, "Play preview")).toBeVisible();
}

test("a voice message can be previewed, sent and played privately by the recipient", async ({
  page,
  browser,
}) => {
  const posts: string[] = [];
  page.on("request", (request) => {
    if (request.method() === "POST" && request.url().endsWith("/conversations"))
      posts.push(request.url());
  });
  await openComposer(page);
  await record(page);
  await button(page, "Play preview").click();
  await expect(button(page, "Pause preview")).toBeVisible();
  await button(page, "Pause preview").click();
  expect(posts).toHaveLength(0);
  await button(page, "Send voice message").click();
  await expect(page).toHaveURL(/#messages\/\d+$/);
  const url = page.url();
  await expect(button(page, "Play voice message").last()).toBeVisible();
  expect(posts).toHaveLength(1);

  const recipient = await browser.newPage({ baseURL: "http://127.0.0.1:3000" });
  try {
    const requests: string[] = [];
    recipient.on("request", (r) => {
      if (r.url().endsWith("/voice")) requests.push(r.url());
    });
    await signIn(recipient, "Lecturer");
    await recipient.setViewportSize({ width: 320, height: 680 });
    await recipient.goto(url);
    const play = button(recipient, "Play voice message").last();
    await expect(play).toBeVisible();
    expect(requests).toHaveLength(0);
    await play.click();
    await expect(button(recipient, "Pause voice message")).toBeVisible();
    await expect(play).toBeVisible();
    expect(requests).toHaveLength(1);
    expect(
      await recipient.evaluate(() => document.documentElement.scrollWidth),
    ).toBe(320);
    await record(recipient);
    await button(recipient, "Send voice message").click();
    await expect(button(recipient, "Play voice message")).toHaveCount(2);
    await page.reload();
    await expect(button(page, "Play voice message")).toHaveCount(2);
    await button(page, "Record voice message").click();
    await expect(
      page
        .getByRole("group", { name: "Voice recorder" })
        .getByText("0:01", { exact: true }),
    ).toBeVisible();
    await button(page, "Report member").click();
    await expect(page.getByRole("dialog")).toBeVisible();
    await page.keyboard.press("Escape");
    await expect(button(page, "Play preview")).toBeVisible();
  } finally {
    await recipient.close();
  }
});

test("discarding a clip never posts and keeps the text draft", async ({
  page,
}) => {
  await page.setViewportSize({ width: 375, height: 812 });
  await openComposer(page);
  const posts: string[] = [];
  page.on("request", (r) => {
    if (r.method() === "POST" && r.url().endsWith("/conversations"))
      posts.push(r.url());
  });
  const input = page.getByPlaceholder("Write a message…");
  await input.fill("My unsent text");
  await record(page);
  await button(page, "Discard recording").click();
  await expect(input).toHaveValue("My unsent text");
  await button(page, "Record voice message").click();
  await expect(button(page, "Stop recording")).toBeVisible();
  await button(page, "Discard recording").click();
  await expect(input).toHaveValue("My unsent text");
  expect(posts).toHaveLength(0);
});

test("a denied microphone leaves text messaging available", async ({
  page,
}) => {
  await page.addInitScript(() => {
    navigator.mediaDevices.getUserMedia = async () => {
      throw new DOMException("Denied", "NotAllowedError");
    };
  });
  await openComposer(page);
  await button(page, "Record voice message").click();
  await expect(page.getByText(/allow microphone access/i)).toBeVisible();
  await page.getByPlaceholder("Write a message…").fill("Text still works");
  await expect(button(page, "Send message")).toBeEnabled();
});

test("a failed upload keeps the preview available and the microphone off", async ({
  page,
}) => {
  await page.addInitScript(() => {
    const media = navigator.mediaDevices;
    const capture = media.getUserMedia.bind(media);
    media.getUserMedia = async (options) => {
      const stream = await capture(options);
      Object.assign(window, { testTrack: stream.getAudioTracks()[0] });
      return stream;
    };
  });
  await openComposer(page);
  await record(page);
  const released = () =>
    page.evaluate(
      () =>
        (window as Window & { testTrack?: MediaStreamTrack }).testTrack
          ?.readyState,
    );
  await expect.poll(released).toBe("ended");
  await page.route("**/api/listings/*/conversations", (route) =>
    route.fulfill({ status: 422, json: { message: "Upload failed" } }),
  );
  await button(page, "Send voice message").click();
  await expect(page.getByText("Upload failed")).toBeVisible();
  await expect(button(page, "Send voice message")).toBeEnabled();
  await expect(button(page, "Play preview")).toBeVisible();
  await button(page, "Discard recording").click();
  await button(page, "Record voice message").click();
  await expect(button(page, "Stop recording")).toBeVisible();
  await expect.poll(released).toBe("live");
  await button(page, "Close").click();
  await expect.poll(released).toBe("ended");
});
