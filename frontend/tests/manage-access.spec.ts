import { expect, test, type Page } from "@playwright/test";
import { AxeBuilder } from "@axe-core/playwright";

const office = "http://127.0.0.1:8000";
const origin = "http://127.0.0.1:3000";
const url = office + "/admin/manage-access";

async function openAdmin(page: Page) {
  const headers = { Origin: origin, Accept: "application/json" };
  await page.request.get(office + "/sanctum/csrf-cookie", { headers });
  const csrf = (await page.context().cookies()).find(
    (c) => c.name === "XSRF-TOKEN",
  )!;
  const session = await page.request.post(office + "/api/demo-login", {
    headers: { ...headers, "X-XSRF-TOKEN": decodeURIComponent(csrf.value) },
    data: { role: "admin" },
  });
  expect(session.ok()).toBeTruthy();
  await page.goto(url);
  await expect(
    page.getByRole("heading", { name: "Manage Access", exact: true }),
  ).toBeVisible();
}
function button(page: Page, name: string) {
  return page.getByRole("button", { name, exact: true });
}
function permission(page: Page, name: string) {
  return page.getByRole("switch", { name, exact: true });
}
async function noOverflow(page: Page) {
  expect(
    await page.evaluate(
      () => document.documentElement.scrollWidth - innerWidth,
    ),
  ).toBeLessThanOrEqual(0);
}
async function accessible(page: Page) {
  const { violations } = await new AxeBuilder({ page })
    .withTags(["wcag2a", "wcag2aa", "wcag21aa"])
    .analyze();
  expect(violations.map((v) => [v.id, v.nodes.map((n) => n.target)])).toEqual(
    [],
  );
}

test.beforeEach(async ({ page }) => {
  await openAdmin(page);
});

test("keyboard switches, filtering, guarded drafts and read-only built-ins", async ({
  page,
}) => {
  await accessible(page);
  await button(page, "Collapse all").click();
  await expect(permission(page, "View dashboard")).toBeHidden();
  await button(page, "Expand all").click();
  const query = page.getByPlaceholder("Search permissions");
  await query.fill("dashboard");
  const toggle = permission(page, "View dashboard");
  await expect(toggle).not.toBeChecked();
  await toggle.focus();
  await page.keyboard.press("Space");
  await expect(toggle).toBeChecked();
  await expect(toggle.getByText("Changed")).toBeVisible();
  await expect(
    page.getByText("1 unsaved change", { exact: true }),
  ).toBeVisible();
  const track = await toggle.locator(".ma-track").boundingBox();
  expect(track?.width).toBe(88);
  expect(track?.height).toBe(38);
  await toggle.getByText("View dashboard").dblclick();
  await expect(toggle).not.toBeChecked();
  await toggle.press("Enter");
  await expect(toggle).toBeChecked();
  const warning = page.waitForEvent("dialog").then(async (d) => {
    expect(d.type()).toBe("confirm");
    await d.dismiss();
  });
  await button(page, "People").click();
  await warning;
  await expect(toggle).toBeChecked();
  await button(page, "Review Changes").click();
  await expect(page.getByRole("dialog")).toContainText("View dashboard");
  await button(page, "Go Back").click();
  await button(page, "Discard").click();
  await expect(toggle).not.toBeChecked();
  await page.getByPlaceholder("Search roles").fill("administrator");
  await page.getByRole("button", { name: /Administrator.*member/i }).click();
  await expect(page.getByText("Built-in Role", { exact: true })).toBeVisible();
  await expect(permission(page, "Open the back office")).toBeDisabled();
  await button(page, "Role actions").click();
  await expect(button(page, "Delete Role")).toHaveCount(0);
  await expect(button(page, "Edit Role")).toHaveCount(0);
});

test("a new role starts empty, confirmed grants survive reload and unassigned roles can be deleted", async ({
  page,
}) => {
  const name = "Reading room " + Date.now();
  const dialog = page.getByRole("dialog");
  const reason = dialog.getByLabel("Reason for change");
  await button(page, "New Role").click();
  await dialog.getByLabel("Role name").fill(name);
  await dialog
    .getByLabel("Role description")
    .fill("Direct people to available study rooms.");
  await dialog.getByRole("radio", { name: "Location" }).check();
  await dialog.getByRole("radio", { name: "Green" }).check();
  await dialog.getByRole("checkbox", { name: "Open the back office" }).check();
  await dialog.getByPlaceholder("Search permissions").fill("dashboard");
  await dialog.getByRole("checkbox", { name: "View dashboard" }).check();
  await expect(dialog.getByText("2 selected")).toBeVisible();
  await reason.fill("Open reading room duty");
  await button(page, "Create Role").click();
  await expect(
    dialog.getByRole("heading", { name: "Review Changes" }),
  ).toBeVisible();
  await expect(dialog).toContainText("View dashboard");
  await reason.fill("Allow dashboard access during reading room duty");
  await button(page, "Save Changes").click();
  await expect(dialog).toBeHidden();
  await page.reload();
  await page.getByRole("button", { name: new RegExp(name) }).click();
  await expect(permission(page, "View dashboard")).toBeChecked();
  await button(page, "Role actions").click();
  await button(page, "Edit Role").click();
  await dialog.getByLabel("Role name").fill(name + " East");
  await button(page, "Review Changes").click();
  await expect(dialog).toContainText(name + " East");
  await reason.fill("Include the location");
  await button(page, "Save Changes").click();
  await expect(
    page.getByRole("heading", { name: name + " East", exact: true }),
  ).toBeVisible();
  await button(page, "Role actions").click();
  await button(page, "Delete Role").click();
  await expect(dialog).toContainText(name + " East");
  await reason.fill("Pilot complete");
  await button(page, "Delete Role").click();
  await expect(dialog).toBeHidden();
  await expect(page.getByText(name + " East", { exact: true })).toHaveCount(0);
});

test("a metadata-only role edit keeps its draft warning through review", async ({
  page,
}) => {
  await page.getByRole("button", { name: /^Report Reviewer.*member/i }).click();
  await expect(
    page.getByRole("heading", { name: "Report Reviewer", exact: true }),
  ).toBeVisible();
  await button(page, "Role actions").click();
  await button(page, "Edit Role").click();
  const dialog = page.getByRole("dialog");
  const name = dialog.getByLabel("Role name");
  await name.fill("Report Reviewer East");
  await button(page, "Review Changes").click();
  await expect(
    dialog.getByRole("heading", { name: "Review Changes" }),
  ).toBeVisible();
  await expect(dialog.getByLabel("Reason for change")).toBeEmpty();
  expect
    .soft(
      await page.evaluate(() => {
        const unload = new Event("beforeunload", { cancelable: true });
        window.dispatchEvent(unload);
        return unload.defaultPrevented;
      }),
    )
    .toBe(true);

  await button(page, "Go Back").click();
  await expect(name).toHaveValue("Report Reviewer East");
  const prompts: string[] = [];
  page.once("dialog", async (prompt) => {
    prompts.push(prompt.type());
    await prompt.dismiss();
  });
  await button(page, "Cancel").click();
  expect(prompts).toEqual(["confirm"]);
  await expect(name).toHaveValue("Report Reviewer East");
});

test("a closed People drawer stays closed on language change", async ({
  page,
}) => {
  await page.goto(office + "/admin/users");
  await page
    .getByLabel("Find by name or exact Norton ID")
    .fill("demo-lecturer");
  await button(page, "View Sopheak Lim").click();
  await page.getByRole("link", { name: "Manage Roles", exact: true }).click();

  const drawer = page.getByRole("dialog");
  await expect(drawer).toContainText("Sopheak Lim");
  await expect(page).toHaveURL(/[?&]person=\d+/);
  await drawer.getByRole("button", { name: "Close", exact: true }).click();
  await expect(drawer).toBeHidden();
  await expect.soft(page).not.toHaveURL(/[?&]person=/, { timeout: 2000 });

  await page.getByLabel("Language").selectOption("km");
  await expect(
    page.getByRole("heading", { name: "គ្រប់គ្រងសិទ្ធិ", exact: true }),
  ).toBeVisible();
  await expect(page).toHaveURL(/[?&]tab=people(?:&|$)/);
  await expect(drawer).toBeHidden();
});

test("People assignment review preserves overlapping permissions on a phone", async ({
  page,
}) => {
  await page.setViewportSize({ width: 390, height: 844 });
  await button(page, "People").click();
  await page.getByLabel("Search by name or Norton ID").fill("demo-lecturer");
  await expect(button(page, "Manage Roles · Dara Sok")).toBeHidden();
  const manage = button(page, "Manage Roles · Sopheak Lim");
  await manage.click();
  const drawer = page.getByRole("dialog");
  const role = (name: string) =>
    drawer.getByRole("checkbox", { name: new RegExp("^" + name) });
  const reason = drawer.getByLabel("Reason for change");
  await role("Report Reviewer").check();
  await role("Moderator").check();
  const expiry = new Date(Date.now() + 14 * 86400000)
    .toISOString()
    .slice(0, 16);
  await drawer.getByLabel(/Expiration date/).fill(expiry);
  await reason.fill("Two weeks of coverage");
  await button(page, "Review Changes").click();
  await expect(drawer).toContainText("New permissions");
  await expect(drawer).toContainText("Read reports");
  await noOverflow(page);
  await button(page, "Save Changes").click();
  await expect(drawer).toBeHidden();
  await manage.click();
  await role("Moderator").uncheck();
  await reason.fill("Keep only report review");
  await button(page, "Review Changes").click();
  await expect(drawer).toContainText("Permissions kept through other roles");
  await expect(drawer).toContainText("Read reports");
  await expect(drawer).toContainText("Permissions lost");
  await button(page, "Save Changes").click();
  await expect(drawer).toBeHidden();
  await manage.click();
  await role("Report Reviewer").uncheck();
  await reason.fill("End cover");
  await button(page, "Review Changes").click();
  await expect(drawer).toContainText("Permissions lost");
  await button(page, "Save Changes").click();
  await expect(drawer).toBeHidden();
  await expect(page.locator(".ma-people-table")).not.toContainText(
    "Report Reviewer",
  );
});

test("tablet navigation and mobile Khmer text preferences remain usable", async ({
  page,
}) => {
  await page.setViewportSize({ width: 820, height: 1024 });
  await page.locator(".fi-layout-sidebar-toggle-btn").click();
  await expect(
    page.getByRole("link", { name: "Manage Access", exact: true }),
  ).toBeVisible();
  await page.keyboard.press("Escape");
  await page.emulateMedia({ reducedMotion: "reduce" });
  await page.setViewportSize({ width: 390, height: 844 });
  await expect(
    page.getByRole("combobox", { name: "Role", exact: true }),
  ).toBeVisible();
  await page.getByLabel("Text Size").selectOption("large");
  await noOverflow(page);
  await page.getByLabel("Text Size").selectOption("extra");
  await page.getByLabel("Language").selectOption("km");
  await expect(
    page.getByRole("heading", { name: "គ្រប់គ្រងសិទ្ធិ", exact: true }),
  ).toBeVisible();
  await expect(page.locator("html")).toHaveAttribute("data-text-size", "extra");
  await page.setViewportSize({ width: 320, height: 760 });
  await noOverflow(page);
  await accessible(page);
  const toggle = page.getByRole("switch", { name: "មើលផ្ទាំងគ្រប់គ្រង" });
  await expect(toggle.locator(".ma-thumb")).toHaveCSS(
    "transition-property",
    "none",
  );
  await toggle.click();
  await expect(button(page, "ពិនិត្យការកែប្រែ")).toBeInViewport();
  await noOverflow(page);
  await button(page, "បោះបង់").click();
  await expect(toggle).not.toBeChecked();
});

test("view members, help, duplicate and the permission catalog use one editor", async ({
  page,
}) => {
  await button(page, "Help").click();
  await expect(page.getByRole("dialog")).toContainText("How access works");
  await page.keyboard.press("Escape");
  await expect(page.getByRole("dialog")).toBeHidden();
  await page.getByRole("button", { name: /Administrator.*member/i }).click();
  await button(page, "View Members").click();
  await expect(page.getByRole("table")).toContainText("Rina Kim");
  await expect(page.getByRole("table")).not.toContainText("Dara Sok");
  await button(page, "Roles & Permissions").click();
  await button(page, "Role actions").click();
  await button(page, "Duplicate Role").click();
  const dialog = page.getByRole("dialog");
  await expect(dialog.getByLabel("Role name")).toHaveValue(
    "Copy of Administrator",
  );
  await expect(
    dialog.getByRole("checkbox", { name: "Open the back office" }),
  ).toBeChecked();
  await expect(
    dialog.getByRole("checkbox", { name: "Manage custom roles" }),
  ).toHaveCount(0);
  await button(page, "Cancel").click();
  await button(page, "Role actions").click();
  await button(page, "Permission details").click();
  await dialog.getByRole("searchbox").fill("read reports");
  await expect(dialog).toContainText("Report Reviewer");
  await button(page, "Edit permission details · Read reports").click();
  await expect(dialog.getByLabel("Permission name")).toHaveValue(
    "Read reports",
  );
});

test("loss of session overrides a pending draft warning", async ({ page }) => {
  await permission(page, "View dashboard").click();
  await expect(button(page, "Review Changes")).toBeVisible();
  const prompts: string[] = [];
  page.on("dialog", async (event) => {
    prompts.push(event.type());
    await event.dismiss();
  });
  await page.context().clearCookies();
  await page.evaluate(() => window.dispatchEvent(new Event("focus")));
  await expect(page).toHaveURL(origin + "/login", { timeout: 8000 });
  expect(prompts).toEqual([]);
});
