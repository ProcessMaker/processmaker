import { lockFormButtons, unlockFormButtons } from "../../../../resources/js/admin/plugins/installButtons";

const buttons = () => [
  { content: "Cancel", disabled: false, hidden: false },
  { content: "Save", disabled: false, hidden: false },
  { content: "Close", disabled: false, hidden: true },
];

describe("Create Plugin footer buttons", () => {
  test("lock disables Cancel and Save while the install runs", () => {
    const list = buttons();
    lockFormButtons(list);
    expect(list[0].disabled).toBe(true);
    expect(list[1].disabled).toBe(true);
  });

  test("after a failed install Cancel and Save work again, so the user can fix the data and retry", () => {
    const list = buttons();
    lockFormButtons(list);
    unlockFormButtons(list);
    expect(list[0].disabled).toBe(false);
    expect(list[1].disabled).toBe(false);
  });

  test("Close stays hidden after a failure: it is only for a finished install", () => {
    const list = buttons();
    lockFormButtons(list);
    unlockFormButtons(list);
    expect(list[2].hidden).toBe(true);
  });

  test("an empty or partial list is left alone", () => {
    expect(() => lockFormButtons([])).not.toThrow();
    expect(() => unlockFormButtons([{ disabled: true }])).not.toThrow();
  });
});
