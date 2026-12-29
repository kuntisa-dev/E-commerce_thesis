import { expect, test, type Page } from "@playwright/test";

async function signIn(page: Page, role: string) {
  await page.goto("/login");
  await page.getByRole("button", { name: role }).click();
  await expect(page.getByRole("searchbox")).toBeVisible();
}

async function attach(
  page: Page,
  name: string,
  mimeType: string,
  buffer: Buffer,
) {
  const picker = page.waitForEvent("filechooser");
  await page.getByRole("button", { name: "Attach photo or file" }).click();
  await (await picker).setFiles({ name, mimeType, buffer });
}

test("chat previews a photo, rejects archives and delivers private files on mobile", async ({
  page,
  browser,
}) => {
  await signIn(page, "Student");
  await page.getByRole("searchbox").fill("laptop");
  await page.getByRole("heading", { name: /silver laptop/i }).click();
  await page.getByRole("button", { name: "Message seller" }).click();
  const draft = page.getByPlaceholder("Write a message…");
  await draft.fill("Keep this draft");
  const archive = Buffer.from("PK\x03\x04\0\0");
  await attach(page, "archive.zip", "application/zip", archive);
  await expect(page.getByText(/plain TXT up to/).first()).toBeVisible();
  await attach(page, "fake.txt", "text/plain", archive);
  await page.getByRole("button", { name: "Send attachment" }).click();
  await expect(page.getByText(/plain UTF-8 text/)).toBeVisible();
  await page.getByRole("button", { name: "Remove attachment" }).click();
  await expect(draft).toHaveValue("Keep this draft");
  await draft.clear();

  const png = await page.evaluate(() => {
    const canvas = document.createElement("canvas");
    const ctx = canvas.getContext("2d")!;
    ctx.fillStyle = "navy";
    ctx.fillRect(0, 0, 300, 150);
    return canvas.toDataURL().split(",")[1];
  });
  await attach(page, "pickup.png", "image/png", Buffer.from(png, "base64"));
  await expect(page.getByAltText("Photo preview")).toBeVisible();
  await page.getByRole("button", { name: "Send attachment" }).click();
  await expect(page).toHaveURL(/#messages\/\d+$/);

  const recipient = await browser.newPage({
    baseURL: "http://127.0.0.1:3000",
    viewport: { width: 320, height: 680 },
  });
  try {
    await signIn(recipient, "Lecturer");
    await recipient.goto(page.url());
    await recipient
      .getByRole("button", { name: "View photo", exact: true })
      .last()
      .click();
    const image = recipient.getByRole("dialog").getByRole("img");
    await expect
      .poll(() =>
        image.evaluate((node) => (node as HTMLImageElement).naturalWidth),
      )
      .toBe(300);
    await recipient.keyboard.press("Escape");
    const contents = "Meet at noon in the library.";
    await attach(recipient, "pickup.txt", "text/plain", Buffer.from(contents));
    await recipient.getByRole("button", { name: "Send attachment" }).click();
    await expect(
      recipient.getByRole("link", { name: "Download pickup.txt" }).last(),
    ).toBeInViewport();
    expect(
      await recipient.evaluate(() => document.documentElement.scrollWidth),
    ).toBe(320);
    await page.reload();
    const download = page.waitForEvent("download");
    await page
      .getByRole("link", { name: "Download pickup.txt" })
      .last()
      .click();
    const result = await download;
    expect(result.suggestedFilename()).toBe("pickup.txt");
    const stream = await result.createReadStream();
    let bytes = "";
    for await (const chunk of stream) bytes += chunk.toString();
    expect(bytes).toBe(contents);
  } finally {
    await recipient.close();
  }
});
