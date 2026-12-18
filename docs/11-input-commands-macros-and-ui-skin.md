# 11 — Input, mouse, commands, macros, and the UI/skin system

This document specifies how Dream Seeker turns keyboard, mouse, gamepad, and
text input into client commands and server actions, and how the skin/interface
system is modeled, serialized, and manipulated at runtime.

Evidence sources:

- `byondcore.dll` exports, string tables and disassembly (`DungClient`
  command/macro methods, `MouseParams`, `DSStat`, `IFace`/`IWindow*` model).
- `byondwin.dll` control classes (`CI*Ctrl`, `CDIJoystick`, `Gamepad*`,
  `CVHTMLCtrl*`), and `dreamseeker.exe` command/sound/dialog strings.
- Installer files `cfg/byond.dmf` (default skin), `cfg/telnet.dms`,
  `cfg/irc.dms`, `cfg/joysticks.txt`.
- Shipped reference `help/ref/info.html`.

Labels: **Proven** (binary/file), **Shipped reference** (documented behavior in
the shipped help and consistent with binary symbols), **Inferred**.

---

## 1. Input architecture overview

```text
Win32 keyboard / mouse / DirectInput gamepad events
        │
        ├─ keyboard/gamepad → macro tables (skin macro sets, .dms scripts)
        │        └─ command text → DungClient::ParseCommand / ParseUserCommand
        │              ├─ user verb command → server
        │              ├─ client built-in `.command` → Dream Seeker
        │              └─ key/account/hub prompt commands → @ / $ handlers
        │
        ├─ mouse hit testing (GraphicsWnd::HitCid, CIWindowCtrl::HitCid,
        │  CIMapCtrl/CIGridCtrl/CIInfoCtrl) → MouseParams
        │        └─ mouse procs / mouse macros → server command
        │
        └─ input/button/menu/grid events → command execution → server
```

- **Proven**: `DungClient` exposes `ParseCommand`, `ParseUserCommand`,
  `ExpandCommand`, `FullExpandCommand`, `ExecMacro`, `GetMacroMode`,
  `SetMacroMode`, `GetChatMode`, `SetChatMode`, `GetCommandPrefix`,
  `SetCommandPrefix`, `GetCommandHistory`, `GetCommandArgValuesList`,
  `GetDefaultPromptText`, and all `Gen*Command` mouse builders.
- **Proven**: client command queue strings `command queue: irq_com=%p, verb=%hu`,
  `Unexpected call to AddIrqCommand()`, `Unexpected call to DoIrqCommand()`.
  Server/client execution is tick-paced; at most one command/movement per
  server tick, with excess queued (and movement commands discarded when lag
  exceeds tick backlog) (**Shipped reference**).
- **Shipped reference**: the compiler detects which mouse procs a world
  actually defines, so worlds that don't use extra mouse events avoid that
  network overhead.

---

## 2. Mouse input

### 2.1 Mouse procs and signatures

Definable on `/client` and on atoms (`/atom`, `/obj`, `/mob`, `/turf`, `/area`);
client and atom forms receive different leading arguments (**Shipped
reference**, anchor names **Proven** in `byondcore` string tables):

| Proc | Client signature | Atom signature |
|---|---|---|
| `Click` | `Click(object, location, control, params)` | `Click(location, control, params)` |
| `DblClick` | `DblClick(object, location, control, params)` | `DblClick(location, control, params)` |
| `MouseDown` | `MouseDown(object, location, control, params)` | `MouseDown(location, control, params)` |
| `MouseUp` | `MouseUp(object, location, control, params)` | `MouseUp(location, control, params)` |
| `MouseEntered` | `MouseEntered(object, location, control, params)` | same pattern |
| `MouseExited` | `MouseExited(object, location, control, params)` | same pattern |
| `MouseMove` | `MouseMove(object, location, control, params)` | same pattern |
| `MouseDrag` | `MouseDrag(src_object, over_object, src_location, over_location, src_control, over_control, params)` | `MouseDrag(over_object, src_location, over_location, src_control, over_control, params)` |
| `MouseDrop` | same shape as `MouseDrag` | same shape |
| `MouseWheel` | `MouseWheel(object, delta_x, delta_y, location, control, params)` | `MouseWheel(delta_x, delta_y, location, control, params)` |

- `location` is the turf on a map, the statpanel name in an info control, the
  cell in a grid, or blank/varied elsewhere. `control` is the full control ID
  (e.g. `mappane.map`).
- `params` is a parameter string intended for `params2list()`.
- `client.MouseDown`/`MouseUp` old pre-4.0 signatures used `icon_x`, `icon_y`;
  since 514 the `params` string additionally reports all held buttons and a
  separate `button` field.

### 2.2 `MouseParams` and parameter-string format

`MouseParams` is a C++ struct in `byondcore.dll` with exports
`FlagToName(unsigned short)`, `ParamString(const MouseParams*) const`, and
`TurfCid(const PixelPoint&)` (**Proven**). `HitCid`/`HitCidList` in
`GraphicsWnd`, `CIWindowCtrl`, `CIGridCtrl`, `CIInfoCtrl` fill it during hit
testing.

`FlagToName` table (`byondcore.dll` data at `0x1040e490`; **Proven**):

| Bit | Flag name | Constant |
|---:|---|---:|
| 0 | `left` | `MOUSE_LEFT_BUTTON = 1` |
| 1 | `right` | `MOUSE_RIGHT_BUTTON = 2` |
| 2 | `middle` | `MOUSE_MIDDLE_BUTTON = 4` |
| 3 | `ctrl` | `MOUSE_CTRL_KEY = 8` |
| 4 | `shift` | `MOUSE_SHIFT_KEY = 16` |
| 5 | `alt` | `MOUSE_ALT_KEY = 32` |
| 6 | `link` | `MOUSE_LINK = 64` |
| 7 | `xbutton1` | `MOUSE_X1_BUTTON = 128` |
| 8 | `xbutton2` | `MOUSE_X2_BUTTON = 256` |

`MouseParams::ParamString` (disassembly `0x10076600`; **Proven**) builds a
semicolon-separated string from the fields:

1. `icon-x=%hd;icon-y=%hd` — pixel within the icon's pre-transform coordinate
   space, lower-left `(1,1)`; omitted when sentinel `-32768`.
2. `;vis-x=%hd;vis-y=%hd` — screen-space pixel offset from the icon's rendered
   origin; omitted if equal to icon coords or sentinel.
3. Flag fields from the mouse flags word (`left=1`, `right=1`, ..., joined with
   `;`). For protocol `< 0x202` (pre-514), the button field is also ORed into the
   flag set for backward compatibility; for `>= 0x202`, flags and button are
   separate.
4. `button=<name>` from the button field when nonzero.
5. `drag=<name>` when a drag button is active and differs from `button`.
6. `screen-loc=<tilex>:<pixelx>,<tiley>:<pixely>` (format `%hd:%hd,%hd:%hd`)
   when screen coordinates are valid. A grid/cell component may prefix a
   colon-separated cell token; `drag-` and `drop-` prefixes distinguish drag
   source and drop target cells.
7. `drag-cell=...` / `drop-cell=...` (and optional `drop-*` entries) for grid
   drag/drop targets.

Documented `params` fields (**Shipped reference**):

| Field | Meaning |
|---|---|
| `icon-x`, `icon-y` | pixel inside icon (pre-transform; overlay coords relative to parent icon) |
| `vis-x`, `vis-y` | pixel relative to rendered icon's lower-left (omitted if same as icon-x/y) |
| `screen-loc` | `"[tile_x]:[pixel_x],[tile_y]:[pixel_y]"` |
| `left`, `right`, `middle` | buttons involved (old semantics: only the changed button; 514+: all held/involved) |
| `button` | button that changed in this action (since 514) |
| `ctrl`, `shift`, `alt` | modifier keys held |
| `link` | mouse is over/clicking a maptext link |
| `drag` | drag button during unrelated up/down messages in a drag |
| `drag-cell`, `drop-cell` | grid cells involved in drag/drop |
| `drop-*` | additional drop parameters |

### 2.3 Built-in mouse command builders and wire messages

Each `Gen*Command(MouseParams)` converts the parameters into an internal mouse
command that is either executed locally as a mouse macro/verb or sent to the
server (**Proven** via disassembly; symbol RVAs in
`appendices/byondcore.dll.exports.tsv`):

| Exported method | Builder VA | Internal command/message type |
|---|---:|---:|
| `DungClient::GenClickCommand` | `0x10088250` → `0x1002c610` | 3 |
| `DungClient::GenDblClickCommand` | `0x100882d0` → `0x1002c6c0` | 4 |
| `DungClient::GenMouseUpCommand` | `0x100884e0` → `0x1002cc30` | 5 |
| `DungClient::GenMouseDownCommand` | `0x10088390` → `0x1002c8a0` | 6 |
| `DungClient::GenMouseDropCommand` | `0x10088440` → `0x1002ca70` | 7 |
| `DungClient::GenMouseDragCommand` | `0x100883c0` → `0x1002c930` | 8 |
| `DungClient::GenMouseOverCommand` | `0x100884b0` → `0x1002cba0` | 9 |
| `DungClient::GenMouseMoveCommand` | `0x10088480` → `0x1002cb10` | `0x1c` (28) |
| `DungClient::GenMouseDragMoveCommand` | `0x10088400` → `0x1002c9d0` | `0x1d` (29) |
| `DungClient::GenMouseWheelCommand` | `0x10088510` → `0x1002ccc0` | distinct wheel builder (`0x42` writer path) |

The single-target builders route through `0x10029750` and the two-target
drag/drop/drag-move builders through `0x100299c0`; both serialize the primary
and secondary `MouseParams` (including `ParamString` output) into the command
buffer. `ObjectCommand_CIO(const char*, Cid, uchar)` and `ParseCommand_CIO`
handle command execution against a hit object. Built-in textual commands
`.click`, `.dblclick`, `.mouse up`, `.mouse down`, `.mouse drop`,
`.mouse drag`, `.mouse over`, `.mouse move`, `.mouse drag-move`,
`.mouse wheel` correspond to these events (**Proven** strings in
`byondcore.dll` around the built-in command table; **Shipped reference** says
they are normally generated by mouse events and only enterable in standard
input via the Client menu).

### 2.4 Hit testing and mouse pointers

- Hit testing walks the sorted `MapIconList`/`IconList` from top to bottom using
  `GraphicsWnd::HitCid`/`SubHitCid` (and `CIWindowCtrl::HitCid` for non-map
  controls) and fills `MouseParams`; map text links are separately hit-tested by
  `MapTextLink::HitTest(short,short)` / `GetMapTextHover` (**Proven**).
- `mouse_opacity` values (**Shipped reference**):
  - `0` — invisible to mouse.
  - `1` (default) — hit only where the icon is opaque.
  - `2` — always hit, even on transparent pixels.
  - Overlays/underlays/images are not independent targets: their
    `mouse_opacity` is ignored in favor of the owning atom. `vis_contents` are
    separate objects and do use their own value. On a `PLANE_MASTER`: 0 disables
    all mouse targeting on the plane; 1 keeps objects targetable but not the
    master; 2 also makes the master targetable.
- `appearance_flags & PASS_MOUSE` forwards hits on a `render_source` copier to
  the source object; `mouse_drop_zone` is only visual (indicates a valid drop
  site while dragging); `TILE_BOUND` affects visibility culling.
- Pointer variables (**Shipped reference**):
  - `atom.mouse_over_pointer` (default `MOUSE_INACTIVE_POINTER=0`)
  - `atom.mouse_drag_pointer`, `atom.mouse_drop_pointer`
  - `client.mouse_pointer_icon` (custom icon)
  - `atom.mouse_drop_zone` (0/1)
- Built-in pointer constants (**Proven**): `MOUSE_INACTIVE_POINTER=0`,
  `MOUSE_ACTIVE_POINTER=1`, `MOUSE_DRAG_POINTER=3`, `MOUSE_DROP_POINTER=4`,
  `MOUSE_ARROW_POINTER=5`, `MOUSE_CROSSHAIRS_POINTER=6`,
  `MOUSE_HAND_POINTER=7` (value 2 is not defined in the prelude). Custom icons/
  icon states are resolved via `DungClient::GetCidPointer(Cid, PointerModeEnum,
  PointerEnum*, unsigned long*)` and `RefreshCursors`; DMI hotspot metadata
  (`IconList::GetHotspot`) supplies the cursor hotspot (**Proven** exports).

### 2.5 Mouse macros

Skin macro sets can define mouse actions (`MouseDown`, `MouseUp`, `MouseClick`,
`MouseDblClick`, `MouseOver`, `MouseMove`, `MouseDrag`, `MouseDragMove`,
`MouseDrop`, `MouseWheel`) that replace/before-hook the normal mouse verbs;
they should target `set instant=1` verbs (**Shipped reference**). Their command
strings support embedded fields (expanded by client command engine, strings/
logic in `dreamseeker.exe` around `0x8eb00–0x8ec80`, **Proven** keyword tables):

```text
action  src  loc  button  drag  buttons  keys  over  id  icon  tile  vis
screen_loc  screen  screen_tile  screen_offset  delta
left right middle shift ctrl alt link cell drag-cell drop-cell params
```

- `src.` / `over.` prefixes select drag-source vs drop-target values (e.g.
  `src.loc`, `over.loc`, `src.id`, `over.id`, `src.keys`); `.x`/`.y` extract
  coordinates from comma-separated vector values.
- `params` yields the default parameter string; `keys`/`buttons` are
  comma-separated lists.
- Mouse targets usable in `map-to`: `Mouse`, `MouseLeftButton`,
  `MouseRightButton`, `MouseMiddleButton`.

---

## 3. Keyboard, gamepad, and script macros

### 3.1 Input devices

- **Proven (binary)**: `byondwin.dll` implements `CDIJoystick`, `Gamepad`,
  `GamepadMap`, `NiceGamepadState`, `DIGAMEPADSTATE`, `CJoystickSetupDlg`.
  Exports include device enumeration (`Enumerate_Joysticks`, `AddDeviceInfo`),
  `CreateDevice`, `InitDevice`, `PollDevice`, `GetAxisCount`, `GetButtonCount`,
  `GetJoystickRawState`, `GetJoystickStateInfo`, `GetMap`, `SaveMap`,
  `SetAnalogCallback`, `SetButtonCallback`, `SetDpadCallback`,
  `SetRawCallback`, `AxisToFloat`, `AxesToFloat`, `ToMouse`, and
  `RunControlPanel`. The interface uses DirectInput 8-style GUID/device types
  and error strings (`DIERR_*`, `IDirectInputDevice8::Poll`); no static
  `dinput8.dll` import appears in the PE import table, so it is resolved
  dynamically (or linked through delay-load) — dynamic loading is **Inferred**.
- Up to **four gamepads** are supported; button/axis names and layout are in
  the shipped reference (§3.4).
- **Proven** client config: `cfg/joysticks.txt` maps controller names/vendor/
  product IDs to BYOND-friendly button names and axis indices. Recognized keys:
  controller name header, `vendor`, `product`, `buttons`, `axes`,
  `axisbuttons`. Example entries include Xbox One/360/F310/Afterglow, Logitech
  Dual Action, DualShock PS4 "Wireless Controller", PS4 vendor 1356 product
  2508, generic USB joystick vendor 121.

### 3.2 Macro syntax and lookup

- A **macro set** is a named collection (`macro "name"` in `.dmf`) referenced by
  a window's `macro` parameter. Entries map a key/button name (`name`) to a
  `command`, optionally `map-to` (remap one input to another, mainly gamepad),
  `pass-through`, `is-disabled`, and an `id` used when the macro has no id
  (can be referenced by its key combination, e.g. `macro1.Ctrl+E`) (**Proven**
  `IMacro`/`IMacroElem`, `cfg/byond.dmf`; behavior **Shipped reference**).
- Modifiers in the macro name: `SHIFT+`, `CTRL+`, `ALT+`, `+REP` (repeat while
  held), `+UP` (fire on release). Case/order-insensitive. Old pre-507 scripts
  used bare characters for Alt macros; modern names match `.dmf` format.
- Special macros: `Any` / `Any+UP` (any key/gamepad button; `[[*]]` expands to
  key/button name), `GamepadRaw` (`[[id]]` = `Button0..15`/`Axis0..11`,
  `[[value]]`, `[[*]]` = id + value).
- Default gamepad mapping maps D-pad buttons to arrow keys if the project
  defines no gamepad mappings; mapping any directional button to `None`
  overrides defaults.
- **Proven** internal mode/history strings: `old_macros`, `new_macros`,
  `ALT+`, `+REP`, `Alias loop!`, `macro recursion level too deep`,
  `infinitely recursive macro suspected` (the last two are DM compiler macro
  errors; macro script alias loop is a client runtime error).

### 3.3 Client scripts (`.dms` / `client.script`)

**Proven** from `cfg/telnet.dms`, `cfg/irc.dms`, binary strings and
`IMacro`/`IMenu` model; grammar summarized in the shipped reference:

- Scripts are DM-like mini-programs defining `#define` constants (including
  `URL`, `PASSWORD_TRIGGER`), `#include` (e.g. `#include<telnet.dms>`),
  `<STYLE>...</STYLE>` HTML/CSS blocks, `command_text`, `alias` blocks, and
  `macro` blocks. The parser emits errors such as `expected end of macro
  block`, `expected end of alias block`, `expected end of config block`,
  `expected definition name`, `expected ')' or argument definition`,
  `statement syntax error`, `unrecognized setting`, `expected string`,
  `invalid parse type`, `unterminated or invalid embedded expression`,
  `unexpected text in script`, `badly terminated html block` (**Proven**
  strings; `config` block is recognized by the parser but its full syntax is
  not documented in the shipped reference — **Inferred** stub/config block).
- **Aliases** look like verbs:
  ```dm
  alias/say(msg as text)
      set desc = "speak your mind"
      return "say [msg]"
  ```
  The returned text is executed as a new command; default return is the alias
  name followed by its arguments. Aliases may have `set name`, `set hidden`, and
  copy verb properties; `src` is always the player; alias output is never
  re-interpreted as an alias (prevents loops). Example `telnet.dms` defines
  `Command(T as command_text)` with `set name = ">"`, `set hidden = 1`, and
  direction aliases `.north` ... `.southwest`, `.center` returning movement
  words; `irc.dms` defines IRC command aliases (`away`, `bye`, `channel`,
  `join`, `kick`, `privmsg`, `mode`, `topic`, etc.) and hidden uppercase
  aliases.
- **Macros** in scripts:
  ```dm
  macro
      ALT+I return "inventory"
      ALT+SHIFT+I return "inventory\nequipment" // multiple commands
      ALT+s return "say \..."                    // command to be edited
  ```
  The macro returns command text (newline separates commands). `client.script`
  can be assigned script text (double quotes) or a script file (single quotes);
  player connection/post-connection scripts execute before the world's
  `client.script`, so designer style sheets win. Post-connection defaults:
  `byond.dms`, `telnet.dms`, `irc.dms`; `LoadDefaultScript` in core.

### 3.4 Built-in keys and gamepad names

**Shipped reference**:

- Keyboard: `A–Z`, `0–9`, `Numpad0–9`, `North` (Up), `South` (Down), `East`
  (Right), `West` (Left), `Northwest` (Home), `Southwest` (End), `Northeast`
  (Page Up), `Southeast` (Page Down), `Center` (Numpad 5), `Return`, `Escape`,
  `Tab`, `Space`, `Back`, `Insert`, `Delete`, `Pause`, `Snapshot`, `LWin`,
  `RWin`, `Apps`, `Multiply`, `Add`, `Subtract`, `Divide`, `Separator`, `Shift`,
  `Ctrl`, `Alt`, `VolumeMute/Up/Down`, `MediaPlayPause`, `MediaStop`,
  `MediaNext`, `MediaPrev`.
- Gamepad buttons (first pad; `Gamepad2..4` for others): `GamepadFace1..4`
  (A/B/X/Y or cross/circle/square/triangle), `L1`, `R1`, `L2`, `R2`, `Select`,
  `Start`, `L3`, `R3`, `GamepadUp/Down/Left/Right` and virtual diagonals
  `UpLeft/UpRight/DownLeft/DownRight`.
- Analog sticks: `GamepadLeftAnalog`, `GamepadRightAnalog` (command gets `[[x]]`,
  `[[y]]`, `[[*]]` = `x,y`; can map to `GamepadDir`, `GamepadDir4`, or `Mouse`).
- D-pads: `GamepadDir` (8-way), `GamepadDir4` (cardinal); `[[*]]` is direction
  number (may be 0); map-to targets are pad-local automatically.
- `GamepadRaw`/`GamepadNRaw` bypass dead-zone/mapping processing.

---

## 4. Command and macro execution system

### 4.1 Command parsing and expansion (`DungClient`, `byondcore`)

- **Proven exports**: `ParseCommand(const char*, uchar, uchar, uchar)`,
  `ParseUserCommand(...)`, `ExpandCommand(const char*, uchar)`,
  `FullExpandCommand(const char*, uchar)`, `ExecMacro(const char*)`,
  `ObjectCommand_CIO(const char*, Cid, uchar)`, `ParseCommand_CIO(const
  char*, uchar)`, `GetCommandPrefix`/`SetCommandPrefix`,
  `GetCommandHistory`/`GetCommandArgValuesList`, `GetDefaultPromptText`,
  `GetChatMode`/`SetChatMode`, `GetMacroMode`/`SetMacroMode`.
- **Proven strings**: command prefixes emitted by the prompt help:
  - `.` — built-in/hidden client command
  - `@` — key/Hub login command
  - `$` — account/Hub command prompt
  - `>` in `telnet.dms` is an alias-defined prompt (`command_text = "> "`)
  - `command_text` / `command_prompt` client vars control the prompt text.
- Alias/macro expansion is byte/character aware. The client script parser has
  `unterminated or invalid embedded expression` and `bad embedded expression
  '%s'` (**Proven** parser errors); command/skin text also supports `[[...]]`
  embedded winget extraction (below). The script parser's exact embedded
  expression grammar was not individually disassembled (**Inferred** relation).
- Command history is per-prefix/type; `GetCommandHistory(int)` and strings
  `No history for %s %s`, `not in history`, `history:`, `actions:`,
  `commands:` show separate history lists for history/actions/commands.
- `client.command_text` default prompt string; `client.default_verb_category`
  controls verb grouping; `client.command` proc? (untraced) — command parsing
  handles typed verbs and default commands.

### 4.2 Built-in client commands (`.commands`)

**Proven** command spellings from `byondcore.dll`/`dreamseeker.exe` string
tables; descriptions from shipped reference or explicit adjacent strings:

| Category | Commands |
|---|---|
| Shell/window | `.options` (Options & Messages), `.quit`, `.reconnect`, `.host` (hosting options when locally hosting), `.reboot` (local host), `.command` (prompt for a command), `.macros`, `.gamepad-mapping`, `.gamepad-setup` |
| Diagnostics | `.profile`, `.status`, `.trace client`, `.debug`, `.screenshot [auto]`, `.configure graphics-hwmode ...`, `.configure sound ...`, `.configure delay ...` |
| UI | `.winset "..."`, `.output`, `.output <control> <text>` |
| Media/particles | `.sound ...`, `.add-particles <ref> <count>` |
| Mouse | `.click`, `.dblclick`, `.mouse up`, `.mouse down`, `.mouse drop`, `.mouse drag`, `.mouse over`, `.mouse move`, `.mouse drag-move`, `.mouse wheel` |
| Movement/telnet | `.north`, `.south`, `.east`, `.west`, `.northeast`, `.northwest`, `.southeast`, `.southwest`, `.center` |
| Login/Hub | `.key`, `.hub`, `.url`, `.resume`, `.logout`, `.ping`, `.prompt`, `.history`, `.write`, `.dantom` (prompt), `.add ban`, `.add friend`, `.add game`, `.list friends`, `.list games`, `.remove ban/friend/game` |
| Key/account prompt aliases | `@download-key`, `@roving-key` (and create/list key prompt actions) |

Additional internal/command strings in the client table: `.script` (run a script
file defining aliases), `.walk`, `.key ...` (send short message to player),
`.prompt`, `.host`, `.dantom`. Some are legacy/prompt-only; the table above is
the set found in binary strings and the shipped reference.

### 4.3 Input control and default command

`input` control parameters (**Shipped reference, proven `CIInputCtrl` methods**):

- `command` — default command prepended to typed commands (`CIInputCtrl::
  GetCommand`, `SetCommand`, `ResetCommand`). If prefixed with `!`, the command
  appears by default in the input box but can be cleared.
- `multi-line`, `is-password`, `no-command` (disable command entry), `on-focus`,
  `on-blur`, `text`.
- History back/forward (`HistoryBack`, `HistoryFwd`, `AddToHistory`,
  `GetHistory`, `GetText`, `SetText`, `PutText`, `SetPassword`, `SetMultiLine`,
  `SetNonCommand`, `SetSync`) are **Proven** `CIInputCtrl` methods.
- Standard client command mode does not accept built-in dot commands like
  `.click` when typed (they are accessible via Client menu) (**Shipped
  reference**).
- `client.control_freak` (**Proven constants** `CONTROL_FREAK_ALL=1`,
  `CONTROL_FREAK_SKIN=2`, `CONTROL_FREAK_MACROS=4`; defaults 0) disables user
  macros, custom skins, Options window, F2 screenshot, and related behavior as
  described in the shipped reference.

### 4.4 Dialogs and prompts

- `input(Recipient, Message, Title, Default) as Type in List` shows a modal
  prompt and sleeps the proc until response; supports verb input types (`text`,
  `num`, `message`, `anything`, `null|...`, lists, objects, colors, files,
  etc.). If recipient isn't a player or cancelled without `null` allowed,
  returns default or crashes on invalid default (**Shipped reference**).
- `alert(Message, Title, Button1, ...)` displays a button dialog (**Shipped
  reference**; `CVMessageBox`/`CVTextDlg`/`CVNumDlg`/`CVFileDlg`/`CVColorDlg`
  implement dialogs in `byondwin.dll`, **Proven**).
- Prompt protocol has typed prompts (`%hu prompt arguments!`, `Unexpected call
  to RemoveServerPrompt`, `Incorrect password for key`, `retype new password to
  verify`, `Entry does not match. Try again.`, `Repeat entry to verify.`,
  `Invalid entry: %s`, `Unexpected dialogue input`), used for key/password
  prompt flows (**Proven** strings).
- Grid/map/info/mouse events feed `ObjectCommand_CIO` and command generation;
  one command per tick is processed.

### 4.5 Embedded `winget` in commands (`[[...]]`)

Commands initiated by skin controls (button `command`, map `on-show`/`on-hide`/
`on-status`, etc.) and macros may embed `[[expression]]` (**Shipped reference**;
format strings `%s as %s`, `{"x":%d,"y":%d}`, `%d,%d`, etc., and string
constants `as`, `arg`, `escaped`, `string`, `params`, `json`, `json-dm`, `raw`,
`null` are **Proven** in `dreamseeker.exe` around `0x8eab0`):

- `[[id.param]]` evaluates `winget` on the named control; `[[param]]` uses the
  control that initiated the command; `parent`/`parent.id` access parent or
  sibling; `.x`/`.y` extract components of position/size values.
- Format suffix `as <type>`:
  - `arg` (default unless quoted): numbers plain, booleans `0/1`, size/pos as
    `"X Y"`, strings DM-escaped and quoted.
  - `escaped`: DM-escaped text without quotes; size/pos with comma separator.
  - `string`: DM-escaped with quotes.
  - `params`: URL-param encoding.
  - `json`: numbers plain, size/pos as `{x,y}` objects, booleans true/false.
  - `json-dm`: JSON escaping without surrounding quotes.
  - `raw`: text representation unchanged.
  - If the whole `[[...]]` is surrounded by double quotes, default is `escaped`.
- Event/macro special values: `[[*]]` is populated by the specific event
  (size in `on-size`, key/button name in `Any`, mouse field value in mouse
  macros, object reference in animation `command`, etc.).

---

## 5. UI/skin architecture

### 5.1 Model and serialization (`byondcore` + `byondwin`)

- **Proven**: abstract interface model in `byondcore.dll`:
  - `IFace` (window collection, `Read`/`Write`, `FormatXML`, `Compile`,
    `ParamsToString`/`StringToParams`),
  - `IWindow` (`ParseParams`, `FormatXML`, `Write`, `Clone`),
  - `IElem` and typed elements `IMainElem`, `IChildElem`, `IMapElem`,
    `IOutputElem`, `IInputElem`, `IGridElem`, `ILabelElem`, `IButtonElem`,
    `IBarElem`, `IInfoElem`, `IBrowserElem`, `ITabElem`, `IMenuElem`,
    `IMacroElem`, plus `IMenu`/`IMacro` (no-id menu/macro entries).
  - Parameter/value model: `IParam`, `IValue`, `IString`, `IBool`, `IEnum`,
    `IColor`, `IPosition`/`IPositionBase`/`IPositionFloat`, `ISize`,
    `StringEditor`. Every element supports `GetParams`, `ListParams`,
    `SetParams`, `EditParams`, `GetEnum`, `FormatXMLBody`, `Write`.
  - `IWindowElem::type2string/string2type/type2elem` map control type names to
    concrete classes; `IWindowElem::WriteDefault` emits default values.
- **Proven XML/dump format strings** (`byondcore.dll` around
  `0x103ab...`/`0x103ac...`):
  ```xml
  <?xml version="1.0" encoding="UTF-8"?>
  <byond-skin>
    <byond-menu> ... <byond-menu-item> ... </byond-menu-item> ...
    <byond-macro> ... <byond-macro-item> ... </byond-macro-item> ...
    <byond-window>
      <byond-window-item type="MAIN"> ...
        <byond-element> ...
  ```
  plus `<id>`, `<byond-macro>`, raw `.dmf` text serializer (`window "name"`,
  `elem`, `type = ...`, parameter lines). `IFace::Compile` compiles `.dmf` text
  to binary/in-memory form; `Read`/`Write` handle IO; `skin_version` and
  `defaultSkin.dms` govern defaults; `.dmf` is also compiled into `.dmb`/rsc.
- **Proven** `IValue`/`IParam` formatting strings: `<value-file>`, `<value-string>`,
  `<value-enum>`, `<value-size x=".." y=".."/>`, `<value-color/>`,
  `<value-color>`, `%0.6f`, enum values `none/None`, `line/Line`, `sunken/Sunken`,
  `stretch`, `tile`, `center`, `vertical`, `horizontal`, `both`, `down/left/right`,
  `pushbutton/pushbox/checkbox/radio`, `distort/blur/normal`, `clockwise/
  counterclockwise`, `yes/no/true/false`, `off/on/...`.

### 5.2 Control types

`IWindowElem` type names **Proven** from type table and `cfg/byond.dmf`; 14
control types (**Shipped reference**):

| Type | `byondwin.dll` implementation (Proven class names) | Purpose |
|---|---|---|
| `MAIN` | `CIMainCtrl`, `CIMainCommonCtrl`, `CIPaneCtrl` | top-level window (`is-pane=false`) or pane (`is-pane=true`) |
| `CHILD` | `CIChildCtrl`, splitter windows | holds one or two panes with a splitter |
| `LABEL` | `CILabelCtrl`, `CNewLabel` | non-interactive text/image label |
| `BUTTON` | `CIButtonCtrl` | pushbutton/pushbox/checkbox/radio with command |
| `OUTPUT` | `CIOutputCtrl`/`CVDMTCtrl` | rich text output |
| `BROWSER` | `CIBrowserCtrl`, `CVHTMLCtrl`/`CVHTMLCtrl2` | embedded HTML browser |
| `MAP` | `CIMapCtrl` | game map display |
| `INFO` | `CIInfoCtrl`, `CIInfoGrid`, `DSStat` | classic statpanel/verb grid |
| `INPUT` | `CIInputCtrl` | command/text input |
| `TAB` | `CITabCtrl`/`CVTabCtrl`, `CIPaneKeeper` | tabbed panes |
| `GRID` | `CIGridCtrl`/`CVDMGridCtrl` | table/list output |
| `BAR` | `CIBarCtrl` | progress bar/slider |
| `WINDOW` | pane/window helper/prototype (no distinct `CIWindowCtrl` base for top-level? `CIWindowCtrl` is common base) | generic window |
| `PANE` | `CIPaneCtrl` | generic pane |

Common control parameters (**Proven** in XML/schema strings; **Shipped
reference**): `id`, `is-disabled`, `parent`, `saved-params`, `type`. Positionable
controls add: `anchor1`, `anchor2`, `background-color`, `border`, `drop-zone`,
`flash`, `focus`, `font-family`, `font-size`, `font-style`, `inner-mouse-pos`,
`is-visible`, `is-transparent`, `mouse-pos`, `on-size`, `outer-mouse-pos`,
`pos`, `right-click`, `size`, `text-color`.

Per-control parameter catalog (from shipped reference and the `param` anchors
plus `byondcore` parameter strings):

- **Bar**: `angle1`, `angle2`, `bar-color`, `dir`, `is-slider`, `on-change`,
  `value`, `width`.
- **Browser**: `auto-format`, `inner-background-color`, `on-hide`, `on-show`,
  `show-history`, `show-url`, `use-title`; plus browser JS APIs and
  `browser-options` global toggle (`find`, `devtools`, `refresh`, `zoom`,
  `byondstorage`).
- **Button**: `button-type` (`pushbutton` default, `pushbox`, `checkbox`,
  `radio`), `command`, `group`, `image`, `is-checked`, `is-flat`, `stretch`,
  `text`.
- **Child**: `is-vert`, `left`/`top`, `right`/`bottom`, `lock`, `show-splitter`,
  `splitter` (percent 0–100), `saved-params="splitter"`.
- **Grid**: `cell-span`, `cells` (`cells.x/y/n`), `current-cell`,
  `enable-http-images`, `highlight-color`, `is-list`, `line-color`,
  `link-color`, `show-lines`, `show-names`, `small-icons`, `style`,
  `visited-color`.
- **Info**: `allow-html`, `has-stats`, `has-verbs`, `highlight-color`,
  `multi-line`, `on-tab`, `prefix-color`, `suffix-color`,
  `tab-background-color`, `tab-font-family`, `tab-font-size`,
  `tab-font-style`, `tab-text-color`, `current-tab`.
- **Input**: `command`, `is-password`, `multi-line`, `no-command`, `on-blur`,
  `on-focus`, `text`.
- **Label**: `align`, `allow-html`, `image`, `image-mode`, `keep-aspect`, `text`,
  `text-wrap`.
- **Macro**: `command`, `map-to`, `name`, `pass-through`.
- **Main**: `icon`, `image`, `image-mode`, `inner-pos`, `inner-size`, `is-pane`,
  `keep-aspect`, `outer-pos`, `outer-size`, `title`, `on-status`; windows:
  `alpha`, `can-close`, `can-minimize`, `can-resize`, `is-fullscreen`,
  `is-maximized`, `is-minimized`, `macro`, `menu`, `on-close`, `screen-pos`,
  `screen-size`, `statusbar`, `titlebar`, `transparent-color`; panes:
  `can-scroll`.
- **Map**: `icon-size`, `letterbox`, `on-hide`, `on-show`, `style`, `text-mode`,
  `view-size`, `zoom`, `zoom-mode` (`normal`/`distort`/`blur`).
- **Menu**: `can-check`, `command`, `group`, `index`, `is-checked`, `name`,
  `category`/`saved-params`/`is-disabled` (default skin uses `category`).
- **Output**: `enable-http-images`, `image`, `legacy-size`, `link-color`,
  `max-lines`, `style`, `visited-color`.
- **Tab**: `current-tab`, `multi-line`, `on-tab`, `tabs` (comma-separated pane
  IDs).
- Additional global/window params from schema strings: `dpi`, `flash`, `focus`,
  `mouse-pos`, `outer-mouse-pos`, `inner-mouse-pos`, `screen-size`,
  `screen-pos`, `outer-size`, `inner-size`, `outer-pos`, `inner-pos`,
  `text-wrap`, `legacy-size`, `letterbox`, `pass-through`, `suffix-color`,
  `prefix-color`, `has-stats`, `has-verbs`, `small-icons`, `show-names`,
  `cell-span`.
- Enum values observed (**Proven** in binary strings/default skin): `border`:
  `none`, `line`, `sunken`; `image-mode`: `center`, `stretch`, `tile`;
  `align`: `center`, `left`, `right`, `top`, `bottom`; `button-type`:
  `pushbutton`, `pushbox`, `checkbox`, `radio`; `zoom-mode`: `normal`,
  `distort`, `blur`; `is-list` booleans; `saved-params` semicolon-separated
  list of parameters persisted between sessions.

### 5.3 Event commands and runtime control creation

- Events run command strings when they occur: `command` (button), `on-close`,
  `on-status`, `on-show`, `on-hide`, `on-tab`, `on-focus`, `on-blur`, `on-size`,
  `on-change` (bar), map `on-show`/`on-hide`, label/browser events
  (**Shipped reference**). Event commands support `[[...]]` embedded wingets,
  with `[[*]]` carrying event-specific data.
- Runtime controls: create by calling `winset()` with a new control ID and
  `type`, `parent`, plus size/pos/anchors; delete runtime-created controls by
  setting `parent` to blank/none. Menus/macros are created the same way (no
  positional info; `name`, plus `command`/`map-to`). Only controls created at
  runtime may be deleted (**Shipped reference**).
- `saved-params` persists chosen control parameters (window `pos;size;
  is-minimized;is-maximized`, splitter, icon-size, max-lines, button checked
  state) in client config per world/server (**Proven** default skin +
  `Config::Modified`/`GetConfig`/`SetConfig` strings).

### 5.4 Runtime skin procs: `winset`, `winget`, `winclone`, `winshow`, `winexists`

**Proven** by prelude proc names/exports (`DungClient`/`IWindow`); behavior from
shipped reference:

- `winset(player, control_id, params)`:
  - `control_id`: window ID, `window.control` decorated ID, unique control ID,
    `:<type>` default control (e.g. `:map`), or `null` for global settings/multi
    control update.
  - `params` string uses `name=value[;name=value...]` (list2params format) or
    associative list. Values with spaces/quotes/backslashes need DM-style
    escaping (often multiple levels deep; prefer list form to avoid escaping
    bugs).
  - Special global winsets: `reset=true` resets skin to initial state removing
    runtime controls; `command=<client command>` (URL-encoded if string form);
    `browser-options=find,devtools,refresh,zoom,byondstorage` with optional `+`/
    `-` prefix per option.
- `winget(player, control_id, params)`:
  - returns plain string for single control/param, or `params2list` format when
    multiple controls/params (separated by `;`); supports wildcard
    `window.*` to enumerate matching controls with the requested params;
    `control_id` forms as for `winset`.
  - sleeps the calling proc while waiting for client response.
  - Special global wingets (`control_id` blank/null): `focus`, `windows`,
    `panes`, `menus`, `macros`, `sound`, `hwmode`, `url`, `num-lock`,
    `caps-lock`, `scroll-lock`, `dpi`, `screen-pos`, `screen-size`.
- `winclone(player, template_window, clone_name)` clones a window/control tree
  (or menu) into new IDs; `winshow(player, window, show=1)` toggles
  `is-visible`; `winexists(player, control_id)` queries existence and also
  sleeps.
- `.winset` client command syntax additionally supports **conditional**
  execution:
  ```text
  condition ? choice1 [: choice2]
  condition uses param=value or param!=value
  multiple params inside a choice are separated by spaces;
  semicolon terminates the conditional expression.
  ```
  Example from default skin:
  `menu.textmode.is-checked=true?mapwindow.map.text-mode=true:mapwindow.map.text-mode=false`.
  In `winset()` proc string form, conditionals are not part of the normal
  name=value parser; `.winset` is the client-side command path that evaluates
  them (**Proven** default skin strings + shipped reference).

### 5.5 Default skin (`cfg/byond.dmf`)

**Proven** file, 713 lines, 40 `elem` entries across 8 top-level blocks (macro set, menu set, six windows). Complete schema/default
values are summarized in [`appendices/default-skin.md`](appendices/default-skin.md).
Key structure:

- Macro set `"macro"`: `CENTER+REP` → `.center`, `NORTHEAST+REP` → `.northeast`,
  `SOUTHEAST+REP` → `.southeast`, `SOUTHWEST+REP` → `.southwest`,
  `NORTHWEST+REP` → `.northwest`, `WEST+REP` → `.west`, `NORTH+REP` → `.north`,
  `EAST+REP` → `.east`, `SOUTH+REP` → `.south`, `F1` → `.options`,
  `F2` → `.screenshot auto`, `SHIFT+F2` → `.screenshot`.
- Menu set `"menu"`: Options and Messages (F1), Quick screenshot (F2), Save
  screenshot as (Shift+F2), Quit, icons submenu (Stretch to fit with
  `icon-size=0`, 32x32, 16x16, separator, Text mode toggle with conditional
  `.winset`).
- Windows/panes:
  - `mainwindow` (`MAIN`, title "Dream Seeker", pos 281,0 size 640x440,
    `macro="macro"`, `menu="menu"`, saved pos/size/min/max) with
    `mainvsplit` (`CHILD`, vertical, left blank initially, right `rpane`),
    `input` (pos 3,420 size 517x20, anchor bottom, saved command, bg `#d3b5b5`),
    `saybutton` ("Chat", pushbox group, command toggles `input.command` to
    `!say \"`), `macrobutton` ("Alt", toggles to `!.alt `), `hostb` ("Host..."
    → `.host`).
  - `mapwindow` (`MAIN` pane, titlebar/statusbar off, can-resize false) with
    `map` (`MAP`, anchor all, `icon-size=0` stretch fit, `text-mode=false`,
    `drop-zone=true`, saved `icon-size`, `on-show`/`on-hide` attach/detach from
    `mainvsplit.left`).
  - `outputwindow` with `output` (`OUTPUT`, `style=".system {color:#ff0000;}"`,
    `max-lines=1000`, link `#0000ff`, visited `#ff00ff`, white bg).
  - `rpane` with `rpanewindow` (`CHILD`), `textb`/`browseb`/`infob` mode buttons
    (pushbox group `rpanemode`, hidden initially, switch `rpanewindow.left` to
    output/browser/info).
  - `browserwindow` with `browser` (`BROWSER`, `show-history=true`,
    `auto-format=true`, on-show/on-hide showing/positioning mode buttons).
  - `infowindow` with `info` (`INFO`, `allow-html=false`,
    `highlight-color=#00aa00`, `multi-line=true`, tab colors, on-show/on-hide).
- `on-show`/`on-hide`/`button.command` examples exercise conditional
  `.winset` expressions, embedded `[[...]]` not needed; default skin uses
  `? :` conditionals, `!=` tests, space-separated multiple assignments, and
  escaped quotes inside `.winset` strings.

### 5.6 Browsers and JavaScript bridge

- `CIBrowserCtrl`/`CVHTMLCtrl` (legacy IE/MSHTML control) and `CVHTMLCtrl2`
  (WebView2 via `WebView2Loader.dll`, `ICoreWebView2*` interfaces) implement
  BROWSER controls (**Proven** classes/imports). `Webrsc.cpp`/`ByondHttpServer`
  serve local skin/resource/browser assets on loopback `127.0.0.1:<port>`
  (**Proven** doc 03/06).
- Browser controls can be driven by `browse()`/`output()`; popup browsers create
  a new window named after the popup window name with inner control
  `browser` (decorated ID `windowname.browser`). `output(params,
  "control:jsfunc")` invokes a JavaScript function with URL-param arguments;
  `browse_rsc`/`\ref[icon]` URLs (`?state=&dir=&frame=&moving=&sheet`) provide
  icons (**Shipped reference**; `browse_rsc`, `browse_text`, `browse_file`
  action strings **Proven** in `byondcore`).
- JavaScript `BYOND` object (**Shipped reference**; strings `BYOND.winset`,
  `BYOND.winget`, `BYOND.command`, `BYOND.topic`, `byond-ready` in binary):
  - `BYOND.winset(id, params)` (camelCase property names accepted).
  - `BYOND.winget(id, props)` returns a Promise resolving to an object of
    `{value, isDefault, red, green, blue, alpha, css}` for colors, `{x,y}` for
    size/pos, etc.
  - `BYOND.command(command)` client command shortcut.
  - `BYOND.topic(params)` URL-encodes and sends to `client.Topic`.
- URL navigation bridge:
  - `byond://winset?id=<control>&<property>=<value>...` performs winset;
    property names may be decorated (`mybutton.is-checked`) if `id` omitted.
  - `byond://winget?callback=<fn>&id=<id/list>&property=<prop/list>[&control=...]`
    calls JavaScript callback with an object (nested color/size/position values).
  - `byondStorage` (`hubStorage`, `serverStorage`, `domainStorage`) provides
    persistent localStorage replacement when enabled by `browser-options`.
- `enable-http-images`, `show-history`, `show-url`, `auto-format`, `use-title`,
  `inner-background-color`, `style`, `allow-html`, `text-wrap` control browser/
  output/label rendering. `browser-options` options: `find`, `devtools`,
  `refresh`, `zoom`, `byondstorage` (all off by default).

### 5.7 Statpanels, verbs, grids, and output controls

- `DSStat` (41 exports, **Proven**) models stat panels and verb panels per
  client: `Init`, `InitSession`, `AddStat`, `DelStat`, `AddStatPanel`,
  `CurStatPanelIs`, `SetCurStatPanel`, `RestoreCurrentPanel`,
  `StartStatUpdate`/`StopStatUpdate`, `RefreshStats`, `RefreshVerbPanel`,
  `RefreshStatCids`, `SetFrontendStatsAreVisible`,
  `SetFrontendVerbsAreVisible`, `VerbsExist`, `ServerSet_show_verb_panel`,
  `StatRegisterNewIcon`. `SetCurStatPanel() called during stat update` and
  `AddStat(%hu) out of bounds (%hu)` are error guards.
- `mob/Stat()` (and `client/Stat()`) runs periodically and calls `stat(name,
  value)` / `statpanel(panel, name, value)`; `statpanel(panel)` returns whether
  the player is viewing that panel; `client.statobj` selects the object whose
  `Stat()` runs; `client.statpanel` selects current panel; verbs appear in the
  verb panel or can be hidden with `set hidden`; `default_verb_category` groups
  them; `show_verb_panel` toggles display (**Shipped reference**; `DSStat`
  methods **Proven**).
- Info controls can be split into separate stat/verb controls via `has-stats`
  and `has-verbs`; grid info output supports atoms/images/links per cell
  (clickable/draggable atoms; transient atoms must persist) and one text style
  per cell; `show-names`, `small-icons`, `show-lines`, `is-list`,
  `cell-span`, `current-cell`, `cells`, `line-color`, `link-color`,
  `visited-color`, `style` control formatting (**Shipped reference**).
- `output(msg, control)` sends text/atom/file/null (clear) to a control; control
  may have `:<cell>` for grids or `:<jsfunc>` for browsers; `:type` selects
  default control; `output()` supports `output(msg,"window.control")`
  decorated IDs and returns/clears semantics per shipped reference.
- Output formatting supports HTML subset, CSS style sheets (style param /
  `<style>` in client.script), DM text macros (`\the`, `\a`, `\an`, `\he`,
  `\his`, `\him`, `\himself`, `\hers`, `\proper`, `\improper`, `\th`, `\s`,
  `\icon`, `\ref`, `\roman`, `\...`, `\t`, `\n`, escapes, `\xNN`, `\uNNNN`,
  `\UNNNNNN`), embedded expressions `[expr]`, links `?src=...`, and `\icon`
  expansion to `<IMG CLASS=icon SRC=\ref[...] ICONSTATE=... ICONDIR=...
  ICONFRAME=...>` (**Proven** strings in `byondcore`/`byondwin`, behavior
  **Shipped reference**).
- `world.map_format` interaction: HUD objects live in screen coordinates
  independent of non-topdown map projection; map controls can have `zoom`,
  `zoom-mode`, `view-size`, `letterbox`, `icon-size`, `text-mode`; `winget`
  special `hwmode`/`sound`/`dpi`/screen geometry supports UI layout.

---

## 6. Evidence and open points

- **Proven**: mouse flag names/constant values, `MouseParams::ParamString`
  structure and protocol `<0x202`/`>=0x202` difference, mouse builder dispatch
  types, all `Gen*Command`/command/macro/UI proc exports, built-in command
  strings, `.dms` script parser errors, default skin full contents, gamepad
  class exports and `joysticks.txt` format, skin XML/type strings, parameter
  names, enum spellings, browser JS command keywords (`as`, `arg`, `escaped`,
  `params`, `json`, `json-dm`, `raw`).
- **Shipped reference**: procedural behavior of mouse procs/pointers, macro
  modifiers/gamepad names, `winset`/`winget`/`winclone`/`winshow`/`winexists`
  semantics, embedded winget formatting rules, controls/params catalogs,
  browser JS API, stat/output behavior.
- **Inferred**: exact mapping of every `.winset`/`.winget` string branch to
  `DungClient` handlers (disassembly not fully traced); dynamic loading path of
  DirectInput8; parser `config` block purpose; exact ordering of fields in
  `MouseParams::ParamString` for uncommon grid drag/drop combinations (the
  format strings and fields are proven; a few bracket/branch details are
  inferred from disassembly).
