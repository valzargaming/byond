# Appendix: default skin (`cfg/byond.dmf`) and skin parameter schema

**Proven** from the installer file `cfg/byond.dmf` (713 lines) and the
serialization/parameter strings in `byondcore.dll`; control/parameter meanings
are **Shipped reference** (`help/ref/info.html`).

## 1. File structure

A `.dmf` file is a sequence of top-level blocks:

```text
macro "<id>"
    elem "<optional id>"
        name = "<key combo / gamepad event>"
        command = "<client command text>"
        is-disabled = false
        ...
menu "<id>"
    elem "<optional id>"
        name = "..."
        command = "..."
        category = "..."
        is-checked = false
        can-check = false
        group = ""
        is-disabled = false
        saved-params = "..."
window "<id>"
    elem "<control id>"
        type = MAIN|CHILD|LABEL|BUTTON|OUTPUT|BROWSER|MAP|INFO|INPUT|TAB|GRID|BAR|WINDOW|PANE
        parameter = value
        ...
```

`IFace::Compile` parses this text; the in-memory model can serialize to XML
(`<byond-skin>`, `<byond-window>`, `<byond-window-item type="...">`,
`<byond-element>`, `<byond-menu>`, `<byond-menu-item>`, `<byond-macro>`,
`<byond-macro-item>`) or back to `.dmf` text.

## 2. Control types and parameters

### 2.1 Common parameters (all controls)

`id`, `is-disabled`, `parent`, `saved-params`, `type`.

### 2.2 Positionable controls (all except Macro/Menu)

`anchor1`, `anchor2` (`none` or `x,y` percentages), `background-color`,
`border` (`none`/`line`/`sunken`), `drop-zone`, `flash`, `focus`,
`font-family`, `font-size`, `font-style`, `inner-mouse-pos`, `is-visible`,
`is-transparent`, `mouse-pos`, `on-size`, `outer-mouse-pos`, `pos` (`x,y`),
`right-click`, `size` (`WxH`), `text-color`.

### 2.3 Per-control parameters

| Control | Parameters |
|---|---|
| `BAR` | `angle1`, `angle2`, `bar-color`, `dir`, `is-slider`, `on-change`, `value`, `width` |
| `BROWSER` | `auto-format`, `inner-background-color`, `on-hide`, `on-show`, `show-history`, `show-url`, `use-title` |
| `BUTTON` | `button-type` (`pushbutton`/`pushbox`/`checkbox`/`radio`), `command`, `group`, `image`, `is-checked`, `is-flat`, `stretch`, `text` |
| `CHILD` | `is-vert`, `left`, `top`, `right`, `bottom`, `lock`, `show-splitter`, `splitter` (0–100 %) |
| `GRID` | `cell-span`, `cells` (`cells.x/y/n`), `current-cell`, `enable-http-images`, `highlight-color`, `is-list`, `line-color`, `link-color`, `show-lines`, `show-names`, `small-icons`, `style`, `visited-color` |
| `INFO` | `allow-html`, `has-stats`, `has-verbs`, `highlight-color`, `multi-line`, `on-hide`, `on-show`, `on-tab`, `prefix-color`, `suffix-color`, `tab-background-color`, `tab-font-family`, `tab-font-size`, `tab-font-style`, `tab-text-color`, `current-tab` |
| `INPUT` | `command`, `is-password`, `multi-line`, `no-command`, `on-blur`, `on-focus`, `text` |
| `LABEL` | `align`, `allow-html`, `image`, `image-mode` (`center`/`stretch`/`tile`), `keep-aspect`, `text`, `text-wrap` |
| `MACRO` | `command`, `map-to`, `name`, `pass-through` |
| `MAIN` | `icon`, `image`, `image-mode`, `inner-pos`, `inner-size`, `is-pane`, `keep-aspect`, `outer-pos`, `outer-size`, `title`, `on-status`; window-only: `alpha`, `can-close`, `can-minimize`, `can-resize`, `is-fullscreen`, `is-maximized`, `is-minimized`, `macro`, `menu`, `on-close`, `screen-pos`, `screen-size`, `statusbar`, `titlebar`, `transparent-color`; pane-only: `can-scroll` |
| `MAP` | `icon-size`, `letterbox`, `on-hide`, `on-show`, `style`, `text-mode`, `view-size`, `zoom`, `zoom-mode` (`normal`/`distort`/`blur`) |
| `MENU` | `can-check`, `command`, `group`, `index`, `is-checked`, `name` (default skin also uses `category`, `saved-params`, `is-disabled`) |
| `OUTPUT` | `enable-http-images`, `image`, `legacy-size`, `link-color`, `max-lines`, `style`, `visited-color` |
| `TAB` | `current-tab`, `multi-line`, `on-tab`, `tabs` (comma-separated pane IDs) |

Additional global/window parameters recognized by the model/serializer:
`dpi`, `outer-size`/`inner-size`/`screen-size` and `.x`/`.y` components,
`outer-pos`/`inner-pos`/`screen-pos`, `mouse-pos`/`inner-mouse-pos`/
`outer-mouse-pos` and `.x`/`.y`, `is-fullscreen`, `text-wrap`, `legacy-size`,
`letterbox`, `pass-through`, `has-stats`, `has-verbs`, `suffix-color`,
`prefix-color`, `small-icons`, `show-names`, `cell-span`.

### 2.4 Event parameters

Controls can execute client commands on events: `command` (button/menu),
`on-size`, `on-close`, `on-status`, `on-show`, `on-hide`, `on-tab`,
`on-focus`, `on-blur`, `on-change`. Commands support `[[...]]` embedded
`winget` expressions and event-specific `[[*]]` values, and `.winset`
conditionals (`condition ? choice1 : choice2`).

## 3. Default skin contents

### 3.1 Macro set `macro` (12 entries)

| Key/name | Command |
|---|---|
| `CENTER+REP` | `.center` |
| `NORTHEAST+REP` | `.northeast` |
| `SOUTHEAST+REP` | `.southeast` |
| `SOUTHWEST+REP` | `.southwest` |
| `NORTHWEST+REP` | `.northwest` |
| `WEST+REP` | `.west` |
| `NORTH+REP` | `.north` |
| `EAST+REP` | `.east` |
| `SOUTH+REP` | `.south` |
| `F1` | `.options` |
| `F2` | `.screenshot auto` |
| `SHIFT+F2` | `.screenshot` |

### 3.2 Menu set `menu` (9 entries)

| Id | Name | Command | Notes |
|---|---|---|---|
| — | `&Options and Messages...\tF1` | `.options` | File |
| — | `&Quick screenshot\tF2` | `.screenshot auto` | File |
| — | `&Save screenshot as...\tShift+F2` | `.screenshot` | File |
| — | `&Quit` | `.quit` | File |
| `stretch` | `&Stretch to fit` | `.winset "mapwindow.map.icon-size=0"` | Icons, group `size`, checked true |
| `icon32` | `&32x32` | `.winset "mapwindow.map.icon-size=32"` | Icons, group `size` |
| `icon16` | `&16x16` | `.winset "mapwindow.map.icon-size=16"` | Icons, group `size` |
| — | (separator) | | Icons |
| `textmode` | `&Text` | `.winset "menu.textmode.is-checked=true?mapwindow.map.text-mode=true:mapwindow.map.text-mode=false"` | Icons, can-check true |

### 3.3 Window `mainwindow` (6 controls)

| Control | Type | Key values |
|---|---|---|
| `mainwindow` | MAIN | pos `281,0`, size `640x440`, anchor none, title `"Dream Seeker"`, titlebar/statusbar true, can-close/minimize/resize true, is-maximized true, macro `"macro"`, menu `"menu"`, alpha 255, border none, saved `pos;size;is-minimized;is-maximized` |
| `mainvsplit` | CHILD | pos `3,0`, size `634x400`, anchors `0,0`–`100,100`, vertical, right `"rpane"`, splitter 50, show-splitter true, saved `splitter` |
| `input` | INPUT | pos `3,420`, size `517x20`, anchors `0,100`–`100,100`, bg `#d3b5b5`, border sunken, saved `command`, multi-line false, is-password false, no-command false |
| `saybutton` | BUTTON | pos `520,420`, size `40x20`, anchor `100,100`–none, text `"Chat"`, pushbox, command `.winset "saybutton.is-checked=true?input.command=\"!say \\\"\" macrobutton.is-checked=false:input.command=\""` |
| `macrobutton` | BUTTON | pos `560,420`, size `30x20`, text `"Alt"`, pushbox, command `.winset "macrobutton.is-checked=true?input.command=\"!.alt \" saybutton.is-checked=false:input.command=\""` |
| `hostb` | BUTTON | pos `590,420`, size `47x20`, text `"Host..."`, pushbutton, command `.host` |

### 3.4 Window `mapwindow` (2 controls)

| Control | Type | Key values |
|---|---|---|
| `mapwindow` | MAIN | pane (`is-pane=true`), titlebar/statusbar false, can-resize false, title `""`, size `640x480` |
| `map` | MAP | anchors `0,0`–`100,100`, `icon-size=0` (stretch to fit), `text-mode=false`, `drop-zone=true`, saved `icon-size`, `on-show=".winset\"mainwindow.mainvsplit.left=mapwindow\""`, `on-hide=".winset\"mainwindow.mainvsplit.left=\"\""` |

### 3.5 Window `outputwindow` (2 controls)

| Control | Type | Key values |
|---|---|---|
| `outputwindow` | MAIN | pane, titlebar/statusbar false, can-resize false, size `640x480` |
| `output` | OUTPUT | anchors all, style `".system {color:#ff0000;}"`, `enable-http-images=false`, `max-lines=1000`, link `#0000ff`, visited `#ff00ff`, background `#ffffff`, saved `max-lines` |

### 3.6 Window `rpane` (5 controls)

| Control | Type | Key values |
|---|---|---|
| `rpane` | MAIN | pane, titlebar/statusbar true, can-resize true, size `640x480` |
| `rpanewindow` | CHILD | anchors all, horizontal, right `"outputwindow"`, splitter 50, show-splitter true, saved `splitter` |
| `textb` | BUTTON | pos `0,0` size `60x20`, hidden, text `"Text"`, pushbox group `rpanemode`, checked true, command `.winset "rpanewindow.left=;"` |
| `browseb` | BUTTON | pos `65,0` size `60x20`, hidden, text `"Browser"`, pushbox group `rpanemode`, command `.winset "rpanewindow.left=browserwindow"` |
| `infob` | BUTTON | pos `130,0` size `60x20`, hidden, text `"Info"`, pushbox group `rpanemode`, command `.winset "rpanewindow.left=infowindow"` |

### 3.7 Window `browserwindow` (2 controls)

| Control | Type | Key values |
|---|---|---|
| `browserwindow` | MAIN | pane, title `"Browser"`, titlebar/statusbar true, can-resize true, size `640x480` |
| `browser` | BROWSER | anchors all, `show-history=true`, `show-url=false`, `auto-format=true`, `use-title=false`, bg `#ffffff`; `on-show`/`on-hide` commands adjust rpane mode buttons and `rpanewindow` |

### 3.8 Window `infowindow` (2 controls)

| Control | Type | Key values |
|---|---|---|
| `infowindow` | MAIN | pane, title `"Info"`, titlebar/statusbar true, can-resize true, size `640x480` |
| `info` | INFO | anchors all, `allow-html=false`, `highlight-color=#00aa00`, `multi-line=true`, `drop-zone=true`, `tab-text-color=#000000`, `tab-background-color=none`, bg `#ffffff`; `on-show`/`on-hide` update rpane buttons/splitter |

## 4. Runtime transformation notes

- Defaults are generated via `IWindowElem::WriteDefault`; all common defaults in
  the file (`anchor none`, `font-family ""`, `font-size 0`, `font-style ""`,
  `text-color #000000`, `background-color none`, `is-visible true`,
  `is-disabled false`, `is-transparent false`, `is-default false`, `border
  none`, `drop-zone false`, `right-click false`, `saved-params ""`) reflect the
  serializer's complete output.
- Conditional `.winset` expressions in the default skin use:
  - `condition ? when_true : when_false`
  - `condition != value ? ...`
  - multiple assignments per branch separated by spaces
  - multiple top-level statements separated by `;`
  - nested escaped quotes (`\"`) because commands are stored in DM strings and
    passed through `.winset "..."`.
- The default window uses `mainwindow.mainvsplit.left=mapwindow` when the map
  window is shown and clears it on hide; `rpane` mode buttons switch the child
  pane's `left` target between `outputwindow`, `browserwindow`, and
  `infowindow`.
