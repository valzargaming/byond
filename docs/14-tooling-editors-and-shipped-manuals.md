# 14 — Tooling, client/daemon/pager UIs, editors, and shipped manuals

This document covers the user-facing tools shipped with BYOND 516.1692 beyond
the DM reference: the Dream Seeker client UI, Dream Maker editing tools and
build/packaging workflow, Dream Daemon hosting/administration UI, the BYOND
pager/launcher, and the older CHM manuals included in the installer. It also
records the exact documentation set shipped in `help/`.

Evidence labels:

- **Proven (binary)**: class names, exports, command strings, bundled files.
- **Shipped manual (CHM/HTML)**: behavior documented in the installer's help
  files. The four `.chm` manuals are dated 2012 (`byond.chm` 2012-07-06,
  `dreamseeker.chm` 2012-07-06, `dreammaker.chm` 2012-06-29,
  `dreamdaemon.chm` 2012-11-14) and describe the BYOND 4.x/5.x-era UI; where
  they conflict with the current `help/ref/info.html` or binary strings, the
  newer reference/binary is authoritative.
- **Inferred** where noted.

---

## 1. Shipped documentation inventory

Installer `help/` directory (**Proven files**):

| File | Size | Contents |
|---|---:|---|
| `help/ref/info.html` | ~2 MB HTML | Full current DM Reference / Dream Maker language reference, Skin reference, Special Notes, Appendix, BYONDAPI |
| `help/ref/index.html`, `contents.html` | — | Reference frame/index and filters (subject filters, dark mode) |
| `help/ref/prettyref.js`, `IE9.js`, `reference.png` | — | Reference UI assets |
| `help/byond.chm` | 29,199 B | Pager/launcher manual (2012): Home, Games, Friends, Active Worlds, Preferences |
| `help/dreamseeker.chm` | 19,982 B | Dream Seeker manual (2012): getting started, Options & Messages, macro editor, preferences, special commands, code profiler |
| `help/dreammaker.chm` | 72,980 B | Dream Maker manual (2012): project/file tree, code/map/icon/menu/macro/window editors, compiling, packaging, release |
| `help/dreamdaemon.chm` | 44,661 B | Dream Daemon manual (2012): loading/starting/joining worlds, settings, players, bans/privacy/friends, messages, topic, logs, profiling, network profile |
| `help/license.txt`, `legal.txt` | — | Legal/license text |

The CHM files are compiled HTML Help archives containing HTML topics plus
screenshots (`*.PNG`). They are separate from the newer `info.html` reference
and provide historical UI workflows not present in the binary-level docs.

---

## 2. Dream Seeker client UI

### 2.1 Main window and Options & Messages

**Proven**: default skin `cfg/byond.dmf` defines `mainwindow` with input box,
Chat/Alt/Host buttons, map/output/info/browser panes (doc 11 §5.5).
**Shipped manual** (`dreamseeker/optionsmessages.html`):

- Dream Seeker shows an **Options & Messages** box on first connection or can
  be opened via `.options` command/skin menu. It has:
  - **Messages** pane for error/debug output (pops up automatically when
    errors occur).
  - **Client menu**: Screenshot..., Reconnect, Macros... (game-wide/global
    user macros), Edit Skin (opens a local copy of the game's skin for Dream
    Maker; reconnecting loads it; old servers use default skin),
    Preferences...
  - **Server menu** (when locally hosting): Host..., Profile..., Reboot,
    etc.
- Special client commands (`dreamseeker/specialcommands.html`, **Proven**
  strings): `.options`, `.quit`, `.reboot`, `.reconnect`, `.host`, `.profile`,
  `.screenshot`, `.screenshot auto` (saves to user `BYOND/screenshots`),
  `.winset`, `.command`, `.configure sound [on/off]`,
  `.configure graphics-hwmode [on/off]`, `.configure delay`, `.sound`,
  `.add-particles`, `.gamepad-mapping`/`.gamepad-setup`, `.macros`,
  `.output`, `.key`, `.hub`, `.url`, `.resume`, `.status`, `.trace client`,
  `.ping`, `.prompt`, `.history`, `.debug`, `.log`, `.script`.

### 2.2 Client preferences

**Shipped manual** (`dreamseeker/preferences.html`, plus binary strings):

- Login to games as Guest if pager is not running (if unchecked, Dream Seeker
  tries to load pager/login before joining).
- Download music and sound effects (disable to silence all games).
- Use graphics hardware for displaying maps (DirectX/D3D9; uncheck to use GDI
  software mode).
- Additional Windows/tray/options settings come from Dream Seeker config
  (`screenshot-dir`, `screenshot-type`, `screenshot-limit`, `graphics-hwmode`,
  `sound`, `delay`, `browser-options` etc — **Proven** strings in
  `dreamseeker.exe`/`DungClient`).

### 2.3 User macro editor

**Shipped manual** (`dreamseeker/macroeditor.html`, **Proven**
`IMacro`/`IMacroElem`/`CNewMappingDlg`):

- Reached from Client | Macros... in Options & Messages.
- Checkbox **Apply to this game only** chooses per-game vs global user macros.
- New Macro... / double-click edit; Find Key... captures any valid key
  combination (e.g. Ctrl+Space).
- Command can be any game command or Dream Seeker special command (`.`).
- Checkboxes **Repeat** (`+REP`, repeat while held) and **When key is released**
  (`+UP`).
- Macro precedence: game-provided macros > user per-game macros > global user
  macros. `control_freak` can disable user macros/skins/options.
- Macro names/grammar and gamepad mapping are in doc 11.

### 2.4 Code/network profiler UI

**Shipped manual** (`dreamseeker/codeprofiler.html`, `dreamdaemon/profilingaworld.html`,
`profilingthenetwork.html`):

- **Code profiler**: Start records proc timing, button becomes Refresh for
  updates, Stop captures final data and stops; Clear empties existing data;
  column sorting by name/time/calls ascending/descending; **Average** checkbox
  switches total ↔ per-call; Copy copies sorted table to clipboard as text.
- **Network profiler** (host/server UI): per-connection rows with User (key or
  IP), Type (matches `client.connection`, e.g. `"seeker"`), In, Out, Time,
  In (speed), Out (speed), sortable, Average toggle, Copy.
- Binary/server exports implement this via `RequestServerProfile`,
  `RequestClientProfile`, `ProfileResults_CIO`, `NetworkProfileResults_SIO`,
  `ServerRecordProc`, HTML/text report generation (`world.Profile` constants in
  doc 12).

### 2.5 Browser/Steam/skin UI details

- `CIBrowserCtrl`/`CVHTMLCtrl2` host legacy IE and WebView2 browser controls;
  `DungThemeManager` supplies native theme colors; `CTaskbarNotifier`/
  `CSystemTray` for tray notifications; `CHubSplash` for the hub splash/loading
  screen with accounts, progress, login, and local/remote URL handling.
- Default skin's `.style`/`.output`/browser toggle and `browser-options` are
  covered in doc 11. `dreamseeker.exe` strings include screenshot save formats
  (`BMP Files|PNG Files|GIF Files|JPEG Files`, `.bmp|.png|.gif|.jpg`,
  `%sscrnshot%d`, `screenshots\`).
- Steam integration: `steam_api.dll`, `SteamUser021`, `SteamFriends017`,
  `STEAMUSERSTATS_INTERFACE_VERSION012`, `SteamAPI_Init`, link/login UI
  (**Proven** strings/imports).

---

## 3. Dream Maker IDE and content editors

### 3.1 Main window / project layout

**Shipped manual** (`dreammaker/*`, **Proven** `dreammaker.exe` MFC classes):

- Window layout: **file/object tree** on left, **edit pane** on right, **message
  pane** below; menus change by file type.
- Project file `.dme` lists includes/libraries/packaging; `.dm` source; `.dmm`
  /`.dmp` maps; `.dmi` icons; `.dmf` skins; `.dms` scripts; `.rsc`/`.dmb`
  generated.
- File tree supports new/open/save/save-all/close/delete/include/organize;
  object tree shows types/vars/procs/verbs and lets double-click edit.
- Syntax editor (`CSyntaxEditCtrl`, `CSyntaxEditBuffer`, 172 exports) supports
  code folding? (not documented in 2012 pages), line numbers, find/replace,
  syntax highlighting colors/fonts, show tabs/spaces, go to line, code
  preferences, macros; indentation is significant (tabs vs spaces warnings).
- Build preferences: **Generate debugging information** (line numbers in
  runtime errors; turn off for release) and **automatically set FILE_DIR for
  sub-directories** (`FILE_DIR` macro lets resources in subfolders be used by
  relative name).
- Message pane shows compiler errors/warnings; double-click jumps to source
  line. Locked `.rsc` error means world is still running.
- Build | Compile (`Ctrl+K`): produces `.dmb` (world instructions + maps) and
  `.rsc` (resources); Build | Clean Compile wipes `.rsc` first; running or
  packaging can also compile.
- Packaging (`packagingaworld.html`): Build | Package Files... creates `.zip`
  with choices:
  - **World Executable Files**: `.dmb` + `.rsc` (+ extra files), public can
    play; no source.
  - **Link to an Online Version**: `.dms` connection script with
    `byond://host:port` (+ extra files); no game files except explicit.
  - **World Source Files**: all source/maps/icons/resources + extra/start file;
    for demos/libraries; only compilation-used files (including single-quoted
    resources) are included.
  - **World Resource Files**: `.rsc` only.
- Releasing to public (`releasingyourcreationtothepublic.html`): upload zip to
  web hosting, create hub entry on byond.com, provide description/tagline,
  optional banner (250×60), icon (64×64 standard, 32×32 small), URLs, download
  link; guilds may feature it.
- Running compiled world (`runningacompiledworld.html`): `.dmb` opened/run in
  Dream Seeker or Dream Daemon; clean compile recommended.

### 3.2 Code editor

**Shipped manual** (`enteringcode`, `findingtext`, `goingtoalinenumber`,
`showingtabsandspaces`, `codepreferences`, `editpane`, `messagepane`):

- Editable `.dm`/`.dms` in edit pane; indentation style must be consistent
  (tabs vs spaces).
- Code preferences control font/size and syntax highlight colors; recommended
  monospace fonts at ~10 pt.
- Find text, go to line number, show tabs/spaces, compiler errors double-click
  to jump to error location.
- **Proven** classes: `CSyntaxEditCtrl`, `CSyntaxEditBuffer`, `SyntaxEditCookie`,
  `CSyntaxEditCtrl` supports selection, undo records, line/column, token
  coloring, search/replace, bracket matching/folding strings in binary.

### 3.3 Map editor and instance editor

**Shipped manual** (`mapeditor.html`, `mapeditormenus.html`,
`instanceeditor.html`; **Proven** `DungBuilder` map-pop API and `map_format`/
`movement_mode` methods in doc 07):

- Map files `.dmm` are 3D tile blocks; multiple maps included in order occupy
  consecutive z-levels (`world.z = 1` for first, next `num_first_z + 1` for
  second).
- Each tile holds one area, any number of turfs, objs, mobs.
- Tools: **add** (left-click place, right-click menu), **delete**
  (`Shift+Left-click`, deletes same-layer tile entries), **fill** block fills,
  **select** region with cut/copy/paste/move (clipboard shared across maps),
  **ALT+click/drag** places/moves movable atoms at arbitrary pixel offsets
  (`step_x`/`step_y`), global map navigator with draggable view box.
- **Instance editor**: map-placed objects are instances of code prototypes;
  edit per-instance vars (name/desc/contents/etc) before runtime, reducing need
  for many prototype subtypes; `MapPopEditBuf`/`VarEditBuf` and
  `EditMapPopVar`/`EditMapPopPopVar`/`EditMapPopPopListVar` implement this.
- Map editor menus cover map format (`TOPDOWN_MAP`, `ISOMETRIC_MAP`,
  `SIDE_MAP`, `TILED_ICON_MAP`), icon size, movement mode, layers/planes,
  resource tree, etc.

### 3.4 Icon editor (DMI)

**Shipped manual** (`iconeditor`, `stateeditor`, `movieeditor`,
`pixmapeditor`, `editingaframe`, `iconanimationsettings`, `directionalicons`,
`movementstates`, `iconstatenames`, `iconsize`, `changingiconcolors`,
`rgbandalphaediting`, `drawingtools`, `alphachannelandopacity`,
`pickingcolors`, `usingselectionspixmapeditor`, `importingandexportingicons`):

- A `.dmi` in BYOND 4.0+ is a **PNG image file with embedded comments** that
  define the icon structure; any PNG editor that preserves comments can modify
  pixels (Dream Maker can edit only 32×32 pixmaps; larger/big icons require
  external 32-bit image editing and copy/paste back).
- Hierarchy: `Icon` (file) → `State` (named `icon_state` graphic) → `Movie`
  (frames/directions) → `Pixmap` (pixel block).
- State editor: create new pixmap/movie/import/copy/paste; delete/cut; save or
  save as/copy; only last change undoable (`Ctrl+Z`).
- Movie editor: per-direction frames and preview animation; frame/direction
  count; copy/paste ranges; edit frame via Enter/double-click; frame count,
  **Rewind** (forward then reverse), **Delay** (in 1/10 s), loop, movement
  states (`M` marker set via F2/Graphic | Edit State...), directional icon
  state count 1/4/8 (diagonals).
- Pixmap editor: drawing tools, selection, color picker, 32-bit RGBA modes
  (**RGB+Alpha**, **RGB only**, **Alpha only**); color replacement across
  entire icon via Colors | Edit...; import from BMP/PNG/etc and export.
- Icon state names (`""` default, arbitrary strings), big icon sizes/multiples
  of 32, hotspot markers (`hotspot = x,y,frame` in DMI metadata; mouse cursor
  uses it).
- **Proven** implementation classes: `DMIcon`, `DMGraphic`, `DMFrame`/
  `DMFrameBase`, `PixBits`/`PixBitsShared`, `IconContext`/`IconContextStub`;
  DMI metadata format in doc 10 §5.1.

### 3.5 Skin editors: window, menu, macro

**Shipped manual** (`windoweditor`, `menueditor`, `macroeditor`):

- **Window editor**: windows and panes; controls added from tool buttons
  (button/label/output/map/browser/etc), drag/resize with grid snap or arrow
  keys (Shift+arrow resizes, no snap), Ctrl multi-select, layout toolbar
  (center/equal size/align/tab order/grid), properties opened by right-click
  with tabs for colors/position/anchors/etc; window/pane names and `macro`/
  `menu` references.
- **Menu editor**: menu sets with submenus, commands/separators, IDs for
  runtime interaction, checkable items and radio groups; assign menu to a
  window's `menu` parameter.
- **Macro editor**: macro sets; double-click empty area creates set/macro;
  standard arrow key macros:
  ```text
  Center .center | East .east | North .north | Northeast .northeast
  Northwest .northwest | South .south | Southeast .southeast
  Southwest .southwest | West .west
  ```
  assign set to window `macro` parameter; supports modifiers/pass-through/
  map-to (see doc 11).
- **Proven** classes/commands: `IWindow`, `IWindowElem`, `IMenuElem`,
  `IMacroElem`, `CIMenuCtrl`, `CIMacroCtrl`, `CNewMappingDlg`, XML `.dmf`
  serialization, default skin in doc 11/appendix.

### 3.6 Compiler output and object-tree display

**Proven** by running `dm.exe` 516.1692 in the lab:

- `dm.exe -l test.dme` prints `Source Files:` including `.dme`, `.dm`, and
  bundled resource filenames (`.dms`, `.dmi`, ...).
- `dm.exe -o test.dme` prints an **XML object tree** rooted `<dm>` with nested
  `<object>`/`<area>`/`<turf>`/`<obj>`/`<mob>` elements, `file="path:line"`
  attributes, `<var>` with `<val>` text, `<proc>`/`<verb>` children, including
  prelude/standard variables (e.g., `north = 1` etc) and project types.
- `dm.exe -code_tree test.dme` dumps the full preprocessed/expanded code tree
  (indented node/operator tree starting from `var`/`const`, including the whole
  embedded prelude and project expressions).
- `dm.exe -dump_map test.dme` writes `dump.dmm` in the DMM map text format:
  ```text
  "a" = ()
  
  (1,1,1, 4,3,1) = {""}
  ```
  (dictionary entries plus coordinate blocks; empty map for no `.dmm` input).
- `-verbose` prints compiler stages:
  `DM compiler version 516.1692`, `loading <dme>`, `including <file>`,
  `Parsing stage complete.`, `Assigning parent types`,
  `Generation pass #1..#4`, `Processing objects`, `saving <dmb>`, error/warning
  summary, `Total time: m:ss`.

---

## 4. Dream Daemon UI

### 4.1 World page / settings

**Shipped manual** (`dreamdaemon/worldsettings.html`,
`startingandstoppingaworld.html`, `loadingaworld.html`,
`joiningaworld.html`, `changingsettingswhileaworldisrunning.html`,
`rebootingaworld.html`, `loggingworldoutput.html`; binary strings in doc 04):

- Load `.dmb` via File | Open/Recent Files/My Games; press **Go**/World | Go
  to host; **Stop**/World | Stop shuts down world and disconnects players.
- **Port**: TCP port; 0 picks random; high 5000–65000 recommended; cannot
  change while running unless closed to new connections and all users logged
  out. Close/Open button closes/reopens port without stopping world.
- **Security** levels (Trusted/Safe/Ultrasafe) and **Visibility**
  (public/private/invisible) as in doc 04; visibility/security can change while
  running (hub update may lag).
- **Join**: World | Join or `byond://localhost:port`; with hub connection the
  Internet address is shown/copyable.
- **Reboot** asks confirmation; warns `world.time` accuracy degrades after ~19
  days running.
- **Logging World Output**: World | Log Session... (F3) chooses/append log file;
  checkbox logs all future sessions. Binary `-log`/`-logself`/`-quiet`/
  `-nologdates`.
- **Send Topic Message...** (World menu): sends arbitrary text to
  `world/Topic()`; built-in commands if not overridden: `ping` (returns user
  count), `Reboot`, `Del` (case-sensitive).
- **Hosting options** (binary): `World`/`Privacy`/`Ban`/`Players` pages,
  host visibility, guest-login toggle, friends/friends-only lists, rejected
  player message.

### 4.2 Players page and interaction

**Shipped manual** (`playerspage`, `playerlistandicons`, `playerinfo`,
`sendingmessagesandannouncements`, `kickingorbanningauser`, `topicmessages`):

- Player list shows current/past players (black vs gray names), Time column
  for login duration, status icons (host/self, friend, kicked/banned).
- Buttons: Info (opens member/people page in browser), **Send Message**
  (`Message from host:\n...` HTML-supported to selected players), **Send
  Announcement** (all players), **Kick** (ejects and creates a session ban by
  default), **Ban** (permanent sticky ban by default), Network Profile.
- Binary equivalents: `SendMessageFromHost`, `SendWorldTopicMsg`,
  `GetBanInfo`/`SetBanInfo`/`GetNextBan`, `GetFriendsInfo`/`SetFriendsInfo`,
  `GetFriendsInUse`, `ClientSetHostingVisibility`, `FindHubUpdate`, hub
  visibility/reporting.

### 4.3 Ban/privacy/friends administration

**Shipped manual** (`banoverview`, `banpage`, `creatinganewban`,
`baninformation`, `banexpiration`, `stickyandkeyonlybans`,
`ipaddressranges`, `editingfriendlists`, `exclusivehosting`, `privacypage`,
`addingandremovingkeys`, `removingaban`):

- Host bans override pager bans and are checked before `world/IsBanned()`;
  friends bypass bans (including pager bans); custom friends lists bypass bans.
- Ban types:
  - **Regular/key ban** by account name (case/space-insensitive via ckey).
  - **IP address/range ban** with subnet mask (e.g. `4.124.32-39.*` →
    address `4.124.32.0`, mask `255.255.248.0`); not sticky.
  - **Sticky ban** spreads to new accounts when hub recognizes same user;
    kicked players receive sticky ban by default.
  - **Game-specific** checkbox ("Apply to this game only") vs global; game
    bans can be modified by world code.
  - Expiration: Never / End of session / At this time (date/time picker);
    expired entries disappear on next login attempt.
  - Reason (host-only) and Message (shown to banned user on eject).
- **Privacy page**: restrict hosting to selected custom lists/pager friends,
  rejection message for rejected players, invitation-only sessions.
- **Friend lists**: custom lists of ckeys; add/edit/remove; players on custom
  list cannot be banned and bypass range/temporary bans; config stored under
  host settings (`friend_flags`, `friends` DB/user config in binary strings).
- **Proven** ban/config strings: `type` values `sticky`, `session`, `time`
  (comma-combinable), `reason`, `message`, `keys`, `IP`, `computer_id`, `time`;
  config keys `sticky`, `session`, `keys`, `whitelist`, `SID`, `guest`;
  `world.IsBanned`/`GetConfig`/`SetConfig` (doc 12).

---

## 5. BYOND pager / launcher / updater

### 5.1 Pager UI

**Shipped manual** (`byond/homepage`, `gettingstarted`, `gamespage`,
`friendspage`, `activeworlds`, `preferences`):

- Pager is portal to games: login with BYOND key/password or guest; Get an
  Account link; Save Password; Forgot Password email option.
- Tabs:
  - **Home**: BYOND news/links.
  - **Games**: watched/favorite games tree; shows live servers, download/play
    options, host in Dream Daemon, info/hub page; Add/Delete watch list.
  - **Friends**: friend list status/location/online, watchers (people who
    added you) optionally hidden via Show watchers, Away/Busy/Online status,
    page users; Members can page any user, non-Members limited to friends/
    replies; sort by location/name; column resizing.
  - **Active Worlds**: list games currently running in Dream Seeker; Game
    Options opens Options & Messages, Close Game shuts down, Add to Games List.
- Menus/File Preferences: Pager Type Public/Private/None; enable HTML pages;
  report my location to watchers; accept pages via email; restore from tray on
  page; separate conversation windows; show offline friends; etc.
- **Proven** core support: `DungPager` (66 exports), `dtclink.cpp`, pager
  command strings (`lookup:`, `online:`, `offline:`, `friend:`, `cofriend:`,
  `unfriend:`, `foe:`, `unfoe:`, `world:`, `status:`, `desc:`, `players:`,
  `host:`, `world_flags:`, `delfile:`, `hubfile:`, `title:`, `url:`,
  `clear:`, `clear worlds:`, `guild:`), `LocalDB` SQLite cache (doc 06).
- **Launcher/pager shell** (`byond.exe`): accounts/Steam login, pager UI,
  updates/install (`pager://updates`, `pager://update:byond`,
  `https://secure.byond.com/...`), cache cleanup, spawns
  `dreamseeker.exe`, `dreamdaemon.exe`, `dreammaker.exe`.
- **DreamDeploy updater** (`dreamdeploy.exe`): checks/terminates running BYOND
  processes, copies staged files, reports update failures; no core imports.

### 5.2 Installer / DirectX / BYONDAPI bundle

**Proven** from unpacked NSIS installer:

- `bin/` executables + DLLs (`byond.exe`, `dreamseeker.exe`, `dreamdaemon.exe`,
  `dd.exe`, `dreammaker.exe`, `dm.exe`, `dreamdeploy.exe`, `byondcore.dll`,
  `byondwin.dll`, `byondext.dll`, `fmodex.dll`, `WebView2Loader.dll`).
- `byondapi/` SDK: `byondapi.h`, `byondapi_cpp_wrappers.{h,cpp}`,
  `byondapi.lib`, `sample/` (MSVC project + Makefile + `main.cpp`).
- `directx/`: DirectX June 2010 runtime redistributables (`DXSETUP.exe`,
  `DSETUP.dll`, `dsetup32.dll`, `dxupdate.cab`,
  `Jun2010_D3DCompiler_43_x86.cab`, `Jun2010_d3dx9_43_x86.cab`) — explains
  D3DX9 43 dependency.
- `cfg/`: `byond.dmf` default skin, `telnet.dms`, `irc.dms`, `stub.dm`,
  `joysticks.txt`.
- `help/`: ref HTML + four CHM manuals.
- NSIS details: uninstaller `uninst.exe`, `$PLUGINSDIR`/`$TEMP` staging; see
  doc 01 for full file/hash table.

---

## 6. Useful file/extension associations

**Shipped manual** and binary classifiers (`Cache.cpp`, compiler):

| Extension | Role |
|---|---|
| `.dme` | project file: includes/libraries/packaging settings |
| `.dm` | DM source file |
| `.dmm` | map file (text dictionary + coordinate blocks; z-level placement in include order) |
| `.dmp` | map-pop/prototype edit data (compiled/serialized map object format) |
| `.dmi` | icon (PNG + DMI comment metadata; v3/v4) |
| `.dmf` | skin/interface file (text or XML `.dmf` model) |
| `.dms` | client script / connection script / macros/aliases |
| `.dmb` | compiled world executable (instructions + maps + tables) |
| `.rsc` | compiled resource container |
| `.sav` | savefile container |
| `.dll`/`.so` | BYONDAPI/external library (Windows/Linux) |

`help/ref/info.html` additionally documents filesystem macros/`FILE_DIR`,
debugging info (`#define DEBUG`, `SHOW_CODE`, `__FILE__`, `__LINE__`,
`__MAIN__`, `__PROC__`, `__IMPLIED_TYPE__`, `__TYPE__`) and compiler
pragmas/warnings (doc 07/12).

---

## 7. Evidence and limits

- **Proven** files, classes, commands, strings, exported control classes,
  bundled SDK/redistributables and help inventory.
- **Shipped manual**: descriptive UI workflows and editor affordances; the
  CHMs are dated 2012 and may omit later UI changes (e.g., WebView2, newer
  browser options, gamepad mapping changes documented in current reference).
- **Inferred**: exact correspondence of some modern binary controls to legacy
  CHM labels; current compiler flags (`0x340`/`0x100`) meanings not fully
  documented in 2012 manuals.
