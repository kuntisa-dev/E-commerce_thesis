(() => {
    const root = document.documentElement;
    const sizes = ["normal", "large", "extra"];
    const sizeKey = "phsar.office.textSize";
    try {
        const saved = localStorage.getItem(sizeKey);
        if (sizes.includes(saved)) root.dataset.textSize = saved;
    } catch {
        /* Browsers can block persistent storage. */
    }

    document.addEventListener("alpine:init", () => {
        Alpine.data("manageAccess", () => ({
            size: root.dataset.textSize || "normal",
            query: "",
            roleQuery: "",
            closed: [],
            leaving: false,
            dialogDirty: false,
            lastFocus: null,
            get changes() {
                const current = this.$wire.keys,
                    original = this.$wire.original.keys;
                return (
                    current.filter((k) => !original.includes(k)).length +
                    original.filter((k) => !current.includes(k)).length
                );
            },
            get formDirty() {
                const w = this.$wire;
                if (!w.editing) return this.dialogDirty;
                // Edit and Review are separate dialogs for the same draft.
                const original = w.original;
                return (
                    w.roleName !== original.name ||
                    w.roleDescription !== original.description ||
                    w.roleIcon !== original.icon ||
                    w.roleColor !== original.color
                );
            },
            get dirty() {
                const w = this.$wire;
                return (
                    this.changes > 0 ||
                    this.formDirty ||
                    w.reason.trim() !== "" ||
                    Object.keys(w.personChanges).length > 0 ||
                    w.personReason.trim() !== "" ||
                    w.personExpiry !== ""
                );
            },
            protectDraft(event) {
                if (!this.leaving && this.dirty) {
                    event.preventDefault();
                    event.returnValue = true;
                }
            },
            leave() {
                return !this.dirty || confirm(this.$root.dataset.warning);
            },
            resize(size) {
                if (!sizes.includes(size)) return;
                root.dataset.textSize = this.size = size;
                try {
                    localStorage.setItem(sizeKey, size);
                } catch {
                    /* Keep this tab's preference. */
                }
            },
            language(select) {
                if (!this.leave()) {
                    select.value = this.$root.lang;
                    return;
                }
                this.leaving = true;
                const url = new URL(location.href);
                url.searchParams.set("lang", select.value);
                url.searchParams.set("tab", this.$wire.tab);
                if (!this.$wire.personId) url.searchParams.delete("person");
                location.assign(url);
            },
            resetSearch() {
                this.query = "";
                this.closed = [];
            },
            async changeTab(tab) {
                if (this.$wire.tab === tab || !this.leave()) return;
                this.resetSearch();
                this.roleQuery = "";
                await this.$wire.switchTab(tab);
            },
            pick(id, select) {
                if (id === this.$wire.original.id) return;
                if (!this.leave()) {
                    if (select) select.value = this.$wire.original.id;
                    return;
                }
                this.resetSearch();
                this.$wire.chooseRole(id);
            },
            async roleAction(action) {
                if (action === "catalog") return this.$wire.openCatalog();
                if (action !== "edit" && this.changes) {
                    if (!this.leave()) return;
                    await this.$wire.discardRole();
                }
                this.$wire.openRole(action);
            },
            matches(value, query) {
                return value
                    .toLocaleLowerCase()
                    .includes(query.trim().toLocaleLowerCase());
            },
            anyMatch(values, query) {
                return values.some((value) => this.matches(value, query));
            },
            get groups() {
                return Array.from(
                    this.$root.querySelectorAll("[data-group]"),
                    (el) => el.dataset.group,
                );
            },
            get allClosed() {
                return (
                    this.closed.length > 0 &&
                    this.closed.length === this.groups.length
                );
            },
            collapseGroups() {
                this.closed = this.allClosed ? [] : this.groups;
            },
            group(id) {
                this.closed = this.closed.includes(id)
                    ? this.closed.filter((item) => item !== id)
                    : [...this.closed, id];
            },
            expanded(id) {
                return !this.closed.includes(id);
            },
            init() {
                this.$watch("query", () => {
                    this.closed = [];
                });
                this.$watch("$wire.personId", (id) => {
                    if (id) return;
                    const url = new URL(location.href);
                    if (!url.searchParams.has("person")) return;
                    url.searchParams.delete("person");
                    history.replaceState(history.state, "", url);
                });
            },
            enabled(keys) {
                return keys.filter((key) => this.has(key)).length;
            },
            has(key) {
                return this.$wire.keys.includes(key);
            },
            changed(key) {
                return this.has(key) !== this.$wire.original.keys.includes(key);
            },
            toggle(key, event) {
                if (event.detail > 1) return;
                const w = this.$wire;
                w.keys = this.has(key)
                    ? w.keys.filter((k) => k !== key)
                    : [...w.keys, key];
            },
        }));

        Alpine.data("accessDialog", () => ({
            filter: "",
            init() {
                if (!this.lastFocus || !this.lastFocus.isConnected)
                    this.lastFocus = document.activeElement;
                this.$nextTick(() => {
                    if (!this.$el.isConnected) return;
                    this.$el.showModal();
                    if (this.$wire.editing) return;
                    const initial = this.signature();
                    this.$watch("signature()", (value) => {
                        this.dialogDirty = value !== initial;
                    });
                });
            },
            signature() {
                const w = this.$wire;
                return JSON.stringify([
                    w.roleName,
                    w.roleDescription,
                    w.roleColor,
                    w.roleIcon,
                    w.initialKeys,
                    w.permissionLabel,
                    w.permissionDescription,
                ]);
            },
            dismiss() {
                const w = this.$wire;
                if (w.dialog === "review") return w.backToDraft();
                if (
                    (this.formDirty || w.reason.trim()) &&
                    !confirm(this.$root.closest(".ma").dataset.warning)
                )
                    return;
                if (w.dialog === "label") return w.openCatalog();
                w.closeDialog();
            },
            restoreFocus() {
                if (this.lastFocus?.isConnected)
                    this.lastFocus.focus({ preventScroll: true });
                this.lastFocus = null;
            },
            destroy() {
                this.dialogDirty = false;
                if (this.$el.open) this.$el.close();
                this.restoreFocus();
            },
        }));
    });
})();
