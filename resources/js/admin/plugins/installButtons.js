// Footer buttons of the Create Plugin modal: [0] Cancel, [1] Save, [2] Close (hidden until the install ends).

/** While the install runs, the form cannot be cancelled or submitted again. */
export function lockFormButtons(buttons) {
  if (buttons.length >= 2) {
    Object.assign(buttons[0], { disabled: true });
    Object.assign(buttons[1], { disabled: true });
  }
}

/**
 * The install failed: the user must be able to fix the repository, the branch or the credentials and try again,
 * or cancel. (On success the buttons stay locked until the server has restarted, then Close replaces them.)
 */
export function unlockFormButtons(buttons) {
  if (buttons.length >= 2) {
    Object.assign(buttons[0], { disabled: false });
    Object.assign(buttons[1], { disabled: false });
  }
}
