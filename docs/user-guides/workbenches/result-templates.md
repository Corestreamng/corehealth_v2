# Result Templates (Lab and Imaging)

<span class="badge-role">ROLE GUARD: SUPERADMIN | ADMIN (Result Templates); LAB SCIENTIST and RADIOLOGIST reach their services lists</span>

**Clinical objective:** keep one master copy of every result layout (the V1 WYSIWYG template a scientist or radiographer fills in), so that a correction made once reaches every test that uses it and every result entry window.

**Who:** hospital administrators set templates up. Lab scientists and imaging staff use them when they enter results.

```mermaid
flowchart LR
    A["Administration → Result Templates<br/>(edit the master template)"] --> B["Every linked Lab / Imaging service<br/>(updated on save)"]
    B --> C["Lab and Imaging result entry<br/>(web and staff app)"]
    D["Lab Services / Imaging Services<br/>→ Build Template: link a service"] --> B
```

---

## 1. Edit a master template

**Where:** sidebar **Administration → Result Templates** (`/v1-result-templates/manage`).

The list shows each template's type (Lab, Imaging, Both), category, status and, under **Linked**, how many services use it.

![Result Entry Templates with the Linked column](/images/workbenches/result-templates-manage.png)

1. Press the pencil on a template. When services use it, the dialog says *Changes saved here will automatically propagate to N linked service(s).*
2. Change the layout in the editor (tables are recommended), and the name, type, category, sort order or description if needed.
3. Press **Save Template**.

![Editing a master template](/images/workbenches/result-templates-edit.png)

The message confirms how many services were updated, for example *Template updated successfully. Propagated to 1 linked service.* From that moment every linked service, and every new result entry for those tests, uses the edited layout.

![Saved and propagated](/images/workbenches/result-templates-saved.png)

| Action | What happens to linked services |
|---|---|
| **Save Template** | They take the new layout. |
| **Deactivate** (status off) | They have no V1 layout while it is inactive; result entry falls back to the V2 structured form if the test has one. |
| **Activate** again | They take the layout back. |
| **Delete** | They are unlinked and have no V1 layout until you link another template. |

Results already entered are not changed: only new result entry uses the edited layout.

---

## 2. Link a test to a master template

**Where:** sidebar **Medical Laboratory → Lab Services** (or **Imaging / Radiology → Services Management → Imaging Services**), then the test's actions menu → **Build Template (V1/V2)** (or **Edit Templates (V1/V2)** when it already has one).

1. Under **Linked V1 Result Template**, choose the template. Only templates of the right type are offered (Lab or Both for lab tests, Imaging or Both for imaging). The read-only preview shows exactly what result entry will show.
2. Optional: build a **V2 (Structured)** form with parameters on the other tab, and choose which of V1 or V2 result entry opens with.
3. Press **Save Templates**.

![Linking a lab test to a master template](/images/workbenches/result-templates-builder-link.png)

- **Manage Templates** opens the master list in a new tab.
- **Unlink V1 Template** removes the link; the test then has no V1 layout.
- A test's V1 layout cannot be edited on the test itself: edit the master template, so every test that shares it stays the same.

The services list shows a badge per test: **V1 Linked**, **V2 Template**, **V1 + V2 Template** or **No Template**.

---

## 3. After an upgrade: existing tests are linked automatically

When this version is installed, each Lab and Imaging test that already had a V1 layout is linked to the master template it matches (same layout, or the same name and heading), and takes the master's current content. So the layouts you edited under **Result Templates** are the ones result entry uses from then on.

Tests that match no master template keep their old layout stored but unused, and show **No Template**. Link them on the test's **Build Template** page, or ask your administrator to run the matching command (see the developer reference).

---

## Downstream handover

The scientist or radiographer opens **Enter Result** on the Lab or Imaging workbench (web or staff app) and gets the linked layout, already filled with the master's rows and normal ranges. Approvers and the printed report show what was entered.

👉 **[Developer reference](/developer/workbenches/laboratory#result-templates-v1-master-templates-and-links)** · [Laboratory guide](/user-guides/workbenches/laboratory) · [Imaging guide](/user-guides/workbenches/imaging)
