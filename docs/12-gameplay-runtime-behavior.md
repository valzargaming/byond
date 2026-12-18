# 12 — Gameplay, runtime semantics, movement, world loop, and built-in datums

This document specifies the DM language/runtime behavior behind gameplay in
BYOND 516.1692: the value/object model, world tick loop, movement and
collision, visibility/eyes/HUD, verbs/stat/topic flow, savefiles, safety and
error handling, and the prelude-backed built-in datums (`sound`, `icon`,
`matrix`, `database`/`query`, `regex`, `generator`, `particles`, `dm_filter`,
`exception`).

Evidence:

- Embedded standard prelude extracted verbatim from `byondcore.dll` to
  [`appendices/dm-standard-prelude.txt`](appendices/dm-standard-prelude.txt)
  (version 516.1692; all constants/defaults below quoted from it are
  **Proven** and also exposed as `#define` macros by the compiler).
- Binary strings/exports in `byondcore.dll`, `byondwin.dll`, and executables;
  `DungBuilder`/`DungServer`/`DungClient` surfaces (`docs/02`, `07`).
- Shipped reference `help/ref/info.html` for documented semantics.
- Protocol/loop observations from `docs/04`, `05`, `09`.

Labels follow the project convention: **Proven**, **Shipped reference**,
**Inferred** unless noted.

---

## 1. Language, value, and object model

### 1.1 Runtime value model

- **Proven** (`08-byondapi-extension-abi.md`, `CByondValue` 8 bytes): `u8 type`,
  3 bytes padding, 4-byte union `{float num}` or `{u32 ref}`.
- Value kinds include null, number (float), string reference (4-byte string
  table ID, `NONE=0xffff`), object/atom/datum/list references, files/resources,
  and special wrapper types. BYONDAPI exposes type classification (`Byond_IsNull`,
  `Byond_IsNum`, `Byond_IsStr`, `Byond_IsList`, `Byond_IsType`, etc.).
- **Reference counting**: objects are reference-counted; DMA/GC frees when
  count hits zero; BYONDAPI has its own reference layer (`ByondValue_IncRef`/
  `DecRef`). Binary strings show `IncRefCount`, `DecRefCount`, `Bad ref`,
  `Del(ref type=%hu)`, `Finished erasure with refcount=%u`.
- **Lists**: dense indexed arrays (`1..len`) plus associative key→value entries
  keyed by text/object; `alist()` produces strictly associative lists; `list()`
  creates dense/assoc combined lists; numeric assoc keys only allowed in
  `alist()`. List length/shape semantics from shipped reference; BYONDAPI
  exposes `ReadList`/`ReadListAssoc`/`CreateDimensionalList`/`ReadListIndex`/
  `WriteListIndex`/`ListAppend`/`ListRemove`.
- **Vectors** (`/vector`, 2 or 3 components; x/y/z; treated like lists for
  indexing/iteration; math ops; `Cross`, `Dot`, `Interpolate`, `Normalize`,
  `Turn`, `size`, `len`) and **pixlocs** (`/pixloc`: loc, x/y/z floats,
  step_x/step_y; `pixloc()`, `bound_pixloc()`) are primitive value objects
  (**Proven** constants/classes/strings + shipped reference).
- **Strings**: UTF-8 byte strings; standard `length`/`copytext`/`findtext` use
  byte positions, with `_char` variants for character counts; invalid cuts
  produce U+FFFD; older ANSI source up-converts to UTF-8 based on locale
  (**Shipped reference**, confirmed by `length_char`/`copytext_char` builtins in
  binary strings).

### 1.2 Type hierarchy and compiler/runtime

- Root type `/datum`; `/atom` derives datum; `/atom/movable` derives atom;
  `/area`, `/turf`, `/obj`, `/mob` derive from atom (area/turf) or movable
  (obj/mob). `/client` is a datum associated with a mob; `/sound`, `/icon`,
  `/image`, `/mutable_appearance`, `/matrix`, `/pixloc`, `/vector`, `/list`,
  `/alist`, `/savefile`, `/regex`, `/database`, `/database/query`, `/generator`,
  `/particles`, `/exception`, `/world` are built-in types.
- **Proven** interface bit masks in prelude:
  `_DM_datum=0x001`, `_DM_atom=0x002`, `_DM_movable=0x004`, `_DM_sound=0x020`,
  `_DM_image=0x040`, `_DM_Icon=0x100`, `_DM_RscFile=0x200`, `_DM_Matrix=0x400`,
  `_DM_Database=0x1000`, `_DM_Regex=0x2000`, `_DM_Special=0x4000`,
  `_DM_Wrapper=0x8000`.
- Compiler version macros: `DM_VERSION` = 516, `DM_BUILD` = 1692 (version
  string 516.1692); `__FILE__`, `__LINE__`, `__MAIN__`, `__PROC__`,
  `__IMPLIED_TYPE__`, `__TYPE__` exist. Prelude is auto-compiled before every
  project; altering its displayed copy has no effect (**Proven** prelude header).
- Compiler supports preprocessor directives `#define`/`#undef`/`#include`/
  `#if`/`#ifdef`/`#ifndef`/`#elif`/`#else`/`#endif`/`#pragma` (`compatibility`,
  `syntax`, `math`, `optimize`, `multiple`, `warn`, `push`/`pop`), `#error`/
  `#warn`, pragma compatibility checks, `-D` command-line macros, incremental
  compile (`.dmb`/`.rsc`/`.dmp`/`.dmm`), `-clean`, `-verbose`, warnings/errors
  controls (**Proven** strings/doc 07).
- **Runtime errors / exceptions**: uncaught runtime errors call `world/Error(
  exception)` with an `/exception` datum (`name`, `desc`, `file`, `line`);
  `try`/`catch`/`throw` supported; `EXCEPTION(m)` macro constructs one; binary
  emits `runtime error: %s`, call stack formatting with source `file,line`,
  `usr`/`src`/`loc`, and suppresses repeated crash messages under overload
  (`Shutting down after encountering too many critical errors`,
  `Warning: further proc crash messages are being suppressed...`). `CRASH(msg)`
  aborts the proc/world path; `ASSERT(c)` macro is in prelude.
- **Loop protection**: `world.loop_checks` (default 1) detects very long loops
  and deep recursion, crashing the proc with guidance to set
  `world.loop_checks=0` or `set background=1`; infinite loops in procs are
  switched to background with warning messages. Compiler warns when disabling
  (`Proven` strings; shipped reference).
- **Calling/external**: `call`, `call_ext`, `load_ext`; external libraries
  restricted by server safety level; `call_ext()` requires constant/known
  library name; BYONDAPI functions exposed via `ByondApi` table
  (`Byond_GetAPI`/`SetAPI`) are documented in `08`.

---

## 2. World runtime and tick loop

### 2.1 World state and defaults

**Proven** prelude/strings/exports; documentation values from shipped reference:

| Var | Default / type | Behavior |
|---|---|---|
| `world.name` | `<world>.dmb` title | world name |
| `world.map_format` | `TOPDOWN_MAP` (0) | format constant: `TOPDOWN_MAP=0`, `ISOMETRIC_MAP=1`, `SIDE_MAP=2`, `TILED_ICON_MAP=32768` |
| `world.maxx/maxy/maxz` | 0 | map dimensions 1..max; if any compile-time dimension nonzero, others default 1; growing fills default turf/area |
| `world.turf`, `world.area`, `world.mob` | prototypes | default map prototypes |
| `world.icon_size` | `"32x32"` (string or width×height) | tile size, affects icon/HUD/offsets |
| `world.fps` | 10 | derived from `tick_lag`: `10 / tick_lag` (read as whole number); resolution 1 ms |
| `world.tick_lag` | 1 | one server tick in 0.1 s units; sleep/animations round to whole ticks |
| `world.tick_usage` | runtime % | approximate percentage of current tick used; >100 means lag |
| `world.map_cpu` | runtime % | percent of tick spent on map updates for clients |
| `world.time` | runtime | server ticks × `tick_lag` (game time, pauses when no players / server idle) |
| `world.realtime`, `timeofday`, `timezone` | runtime | real/wall clock info |
| `world.movement_mode` | `LEGACY_MOVEMENT_MODE` (0) | `LEGACY=0`, `TILE=1`, `PIXEL=2` |
| `world.loop_checks` | 1 | loop/recursion safety check |
| `world.sleep_offline` | 0 | when 1, suspend world while no players are connected even if sleeping procs are waiting; default 0 sleeps only with no players and no pending procs |
| `world.executor` | — | execution environment/executor options; DMB validates executor options |
| `world.hub`, `world.hub_password`, `world.visibility`, `world.status`, `world.game_state` | visibility 1 (visible) | hub reporting/moderation; `game_state` 0 normal, 1 full |
| `world.address`, `world.internet_address`, `world.port` | — | network binding; `OpenPort`/host commands |
| `world.params` | list | parsed `-params` command line via `params2list()` |
| `world.contents`, `world.area`, `world.turf`, `world.mob` | runtime | world atom containers/prototypes |
| `world.system_type` | `"MS Windows"` / `"UNIX"` | platform constant; `byond_version`/`byond_build` expose engine version |
| `world.url`, `world.log`, `world.cache_lifespan` | config | hub/resource/log/cache controls |
| `world.reachable` | — | hub reachability state |

- **Proven** world compile metadata in `.dmb`: `"world bin v516\nmin
  compatibility v514 468\n"`; server validates compatibility and executor
  options; corrupt headers/map data are rejected; old/newer-version worlds are
  rejected with specific messages (`Error: world out of date...`, `Error:
  server is out of date...`).
- **Proven** `DungServer::SetTickerSpeed(float)`, `GetSleepTicks()`,
  `GetServerMemUsage()`, `GetDebugFlag()`, `GetServerSafetyLevel()` and
  `TimeLib` manage tick speed/backlog; server tick can fall behind when procs
  exceed tick budget.
- **Shipped reference**: clients can override `client.tick_lag`/`client.fps`
  (0 = inherit world), usually to tick faster for smooth gliding/pixel
  movement; world.fps above ~40-50 can jitter due to OS clock resolution.

### 2.2 Server tick stages

`byondcore.dll` `slink.cpp`/`Slinkdef.cpp` string tables identify the
per-tick/client update phases; their order in the binary string block is
**Proven** as phase labels, exact execution interleaving is **Inferred** from
that order:

```text
Initial housekeeping
Client loop
  Cleanup
  Per client:
    Deleted images
    HUD update
    Statpanel update
    Map data
      Check eye position
      Update chunks
      Send turfmap updates
      Send changed turfs
      Send turf chunk info
      Look for movable changes
        Send obj changes
        Send mob changes
        Send notable turf visual contents
      Send pending animations
      Check HUD/image visual contents
      Loop through turfs in range
      Movables examined
```

- Client commands/movement are rate-limited to one per server tick; excess
  commands queue. When lag exceeds queue tolerance, stored movement commands
  are discarded to avoid input backlog (**Shipped reference**).
- Map delivery can be parallelized via `-map-threads`/`SetSendMapsThreadCount`;
  map-send threads process client deltas; `<1` disables threading (**Proven**
  `DungServer`/`dd.exe` strings).
- New clients receive bootstrap world/stat/icon/appearance/map messages before
  regular per-tick deltas; the observed fixed bootstrap sequence is documented
  in `05-network-protocol.md` and `evidence/decoded-session.md`.

### 2.3 World lifecycle procs

**Shipped reference** (`world` procs in `byondcore` builtins):

- `world/New()` — first initialization at startup, before players.
- `world/Tick()` — called once per server tick (or as scheduled; used for
  per-tick game logic; `world.tick_usage` available).
- `world/Topic(T, addr, master, key)` — handles `world.Export` / HTTP / hub
  topics; return value must be number/text/null (`Return value from world.Topic()
  must be a number, text, or null` **Proven** string). Topic can access
  `world.Import()` for attached files; GET/POST form data; `STATUS`/`CONTENT`
  for HTTP Export.
- `world/Export(Addr, File, Persist, Clients, Method)` — sends topic/file to
  another BYOND server or HTTP(S) endpoint; sleeps caller until response; POST/
  PUT supported since 516.1664; form data assoc list; returns headers list with
  `STATUS`/`CONTENT` for HTTP.
- `world/Import(File, ...)` — receives files/topic data.
- `world/Del()` — shutdown hook with 30 s timeout for sleeping operations; after
  return all procs are aborted and all objects destroyed.
- `world/Reboot(mode, ...)`, `Repop()` — reload/rebuild world (`DungServer::
  RebootWorld`, `RebootWorldEvent`; messages `(reload the world)`).
- `world/Profile(type, ...)` — CPU/network/profile query and reset using
  `PROFILE_STOP=1`, `PROFILE_CLEAR=2`, `PROFILE_AVERAGE=4`, `PROFILE_START=0`,
  `PROFILE_REFRESH=0`, `PROFILE_RESTART=2` (**Proven** prelude constants);
  profile report strings in binary (`Proc Self CPU Time Total CPU Time Real Time
  Calls`, `/debug?profile`, average/total switches, HTML/text reports).
- `world/OpenPort(port, ...)` — open a CGI/telnet/network port with publicity/
  channel controls (`network communication port` safety prompt); `world.
  IsBanned`, `GetConfig`/`SetConfig`, `GetScores`/`SetScores`, `GetMedal`/
  `SetMedal`/`ClearMedal`, `GetCredits`/`AddCredits`/`PayCredits`,
  `IsSubscribed` require hub/hub-password authorization and can sleep while
  contacting BYOND Central (**Proven** exports/strings; shipped reference
  semantics).
- `world/GetConfig(set, param)` / `SetConfig`: configuration spaces
  `SYSTEM/`, `USER/`, `HOME/`, `APP/` (precedence APP > HOME > USER > SYSTEM);
  sets `env`, `admin`, `ban`, `keyban`, `ipban`; ban fields `type` (sticky,
  session, time), `reason`, `message`, `keys`, `IP`, `computer_id`, `time`;
  writes can trigger safety prompts (`Allow saving ... to ... in configuration
  list ...?`); `Safe Mode` violation messages (**Proven** strings + shipped
  reference).

### 2.4 Server safety modes

**Proven** `ServerSafetyLevel`/`ServerSafetyLevel` values and strings (doc 04):

| Mode | Capabilities |
|---|---|
| `ultrasafe` | no file access; blocks shell and external DLL `call_ext`/`load_ext` |
| `safe` | file access restricted to world directory (`-home` root); default for properly placed world |
| `trusted` | full filesystem/shell access; external libraries allowed or listed in `trusted.txt` |

Safety prompts/errors: `Open a network communication port ...?`, `Allow access
to '...' for reading?`/`reading and writing?`, `Delete '...'?`, `Safety check`,
`Safety violation: tried to access '%s' outside of current directory.`,
`Safety violation: tried to use shell()`, `Safety violation: tried to use
external call_ext() or load_ext()`, `Allow execution of command '%s'?`, `Allow
access to library '%s'?`, `Unable to load library`. `world.env`, `config` admin/
ban files, `shell()`, `fexists`/`fdel`/`flist`/`text2file`/`file2text`/`fcopy`
all run under the active safety level.

---

## 3. Map, movement, collision, and spatial model

### 3.1 Coordinates and geometry

- Map is a 3D block of turfs from `(1,1,1)` to `(maxx,maxy,maxz)`; `z`
  levels independent; `loc` is an atom/container or null; `locs` (read-only list)
  lists all turfs overlapped by a movable's bounding box; atoms appear in each
  covered turf's `contents` even if `loc` is one of them (**Shipped reference**,
  `AddToLocList` string **Proven**).
- Physical position of a movable: `loc` plus `step_x`/`step_y` (offset from
  southwest corner of `loc`), plus bounding box `bound_x`/`bound_y` (left/bottom
  inside icon), `bound_width`/`bound_height`. The lower-left of the physical
  bounding box relative to `loc` is `(step_x + bound_x, step_y + bound_y)`.
  `pixel_x/pixel_y/pixel_w/pixel_z` are **visual only** and never affect
  collision.
- `step_size` is default movement speed (in pixels per step/tick); default is
  full tile. `pixel_step_size` is the old name of `glide_size`.
- `pixloc`: `/pixloc` value object with `x,y,z` floats + `loc`, `step_x`,
  `step_y`; `pixloc(x,y,z)` and `pixloc(atom)` creation, `bound_pixloc` helper;
  invalid coordinates produce `pixloc(x,y,z) requires 3 numbers`, `z=%s is out
  of bounds in pixloc()`, `bad pixloc` etc (**Proven** strings/prelude).
- `bounds()`/`obounds()` return atoms overlapping a rectangle (absolute or
  relative); `bounds_dist(A,B)` returns pixel distance (positive gap, 0
  touching, negative collision); `struct Cid`/`PixelBounds`/`PixelOffsets`
  backing classes are **Proven** exports.

### 3.2 Movement modes

**Proven** prelude constants:

- `LEGACY_MOVEMENT_MODE = 0` — pre-pixel-movement semantics: turfs inspect
  contents in `Enter()`/`Exit()`, dense mobs bump rather than overlap, legacy
  `Cross()` behavior.
- `TILE_MOVEMENT_MODE = 1` — all movable atoms locked to tile grid; `step_x/y/
  size` and bounds must be multiples of `icon_size`/tile boundaries; unexpected
  pixel offsets/bounds are eliminated.
- `PIXEL_MOVEMENT_MODE = 2` — movable atoms use pixel movement unless they carry
  `TILE_MOVER`; turf contents ignored for entry/exit except `Cross()` results.

### 3.3 `Move()` algorithm

**Shipped reference** (exact proc ordering matches binary strings/APIs):

```text
Move(NewLoc, Dir=0, step_x=0, step_y=0)
  A. oldloc.Exit(src) for vacated turfs/areas/containers
     neighbor.Uncross(src) for movables no longer overlapping
     if any fail → movement fails (return 0)
  B. newloc.Enter(src) for newly entered turfs/areas/containers
     neighbor.Cross(src) for movables now colliding (if full success)
     if any fail → invoke Bump(obstacle) for each; slide may stop partway,
       jump fails completely
  C. if not failed:
     update loc/step_x/step_y
     oldloc.Exited(src); neighbor.Uncrossed(src)
     newloc.Entered(src); neighbor.Crossed(src)
  return 1 (jump success) / number of pixels moved (slide) / 0
```

- **Slide vs jump**: a slide is same-z movement between turfs with total pixel
  distance less than `max(step_size, tile_size)`; anything larger, z changes,
  non-turf transitions, or same-turf with no step change is a jump. Long slides
  are subdivided into smaller slides to avoid skipping obstacles; slides can be
  cut short by obstacles and return pixels moved.
- **Enter/Exit/Cross/Uncross defaults** (**Shipped reference**):
  - `Enter(O, oldloc)`: areas/objs/mobs permit by default; turfs in legacy mode
    check density of full-tile contents; non-legacy turf uses `Cross()` only.
  - `Exit(O, newloc)`: permits by default; turfs delegate to `Uncross()` (legacy
    checks full-tile contents).
  - `Cross(O)`: allows overlap unless both atoms dense; both mobs and same
    `group`: allows overlap unless neither uses pixel movement (so tile Bump
    still swaps mobs); non-legacy returns 0 by default if both mobs in same
    group. `Uncross` allows; `Crossed`/`Uncrossed` no default action.
- **Direct `loc`/`step_x` assignment** does not call Enter/Exit/Entered/Exited/
  Cross/Uncross/Bump; only `Move()`/`step`/`walk`/client movement does.
- Objects with `TILE_MOVER` use tile restrictions inside pixel worlds; `TILE_BOUND`
  restricts visibility culling; `density` affects Cross/Enter; `opacity` affects
  light; `area` inheritance/Entered/Exited follows containment.

### 3.4 `step`/`walk` movement helpers

**Proven** built-ins in prelude/strings: `step`, `step_to`, `step_away`,
`step_towards`, `step_rand`, `walk`, `walk_to`, `walk_away`, `walk_towards`,
`walk_rand`, `get_step*`, `get_steps_to`, `turn`, `dir`, `get_dir`, `get_dist`,
`range`, `orange`, `oview`, `view`, `viewers`, `oviewers`, `hearers`,
`ohearers`, `block`, `locate`, `isloc`; all step/walk procs accept optional
speed argument defaulting to atom `step_size`; `client.North/South/East/West/
Northeast/.../Center` call `client.Move()` (shipped reference; `client.Move`
and direction procs **Proven** strings).

### 3.5 Gliding and `animate_movement`

- Gliding visually interpolates moves of up to about `step_size`; beyond that
  it jumps. `glide_size` is in server ticks (scaled to client fps if
  `client.fps` > world fps). `client.glide_size`/pixel_x/y/w/z offset the
  viewpoint. `LONG_GLIDE` makes diagonal glides equal duration to cardinal.
- `animate_movement` constants (**Proven**): `NO_STEPS=0`, `FORWARD_STEPS=1`,
  `SLIDE_STEPS=2`, `SYNC_STEPS=3`.
- Gliding is a visual glitz effect; pixel movement mostly disables gliding
  except when client fps exceeds server fps (**Shipped reference**). Server
  sends pending animations in tick loop; `Ctick.cpp` timing handles tick lag
  compensation.

### 3.6 View, eye, sight, visibility

**Proven** constants/prelude + **Shipped reference** semantics:

- Directions: `NORTH=1`, `SOUTH=2`, `EAST=4`, `WEST=8`, `NORTHEAST=5`,
  `NORTHWEST=9`, `SOUTHEAST=6`, `SOUTHWEST=10`, `UP=16`, `DOWN=32`
  (`#define` macros and legacy `var/const` copies).
- Vision flags: `BLIND=1`, legacy `SEEINVIS=2`, `SEE_MOBS=4`, `SEE_OBJS=8`,
  `SEE_TURFS=16`, `SEE_SELF=32`, `SEE_INFRA=64`, `SEE_PIXELS=256`,
  `SEE_THRU=512`, `SEE_BLACKNESS=1024`.
- Perspective constants: `MOB_PERSPECTIVE=0`, `EYE_PERSPECTIVE=1`,
  `EDGE_PERSPECTIVE=2`. `client.eye` is view center; `client.mob` binds the
  player mob; `EYE_PERSPECTIVE` computes visibility from eye rather than mob;
  `EDGE_PERSPECTIVE` clamps scrolling to map boundaries; combine with `|`.
- `client.lazy_eye`, `virtual_eye`, `edge_limit`, `view`, `client.view`,
  `world.view`: view dimensions/range; `client.dir` rotates map orientation;
  `a-z`/`ATOM`/`client.view` syntax and FOV rules in shipped reference.
- Per-atom visibility/light: `invisibility` (0..101, higher hidden),
  `see_invisible`, `luminosity`, `opacity`, `infra_luminosity`, `see_infrared`,
  `see_in_dark`; `sight` bitmask on mob/client. `view`/`oview` and
  `viewers`/`oviewers` select by visibility/sight; `hearers`/`ohearers` return
  mobs that can hear the center object, using the same range rules with opaque
  objects blocking sound just as they block light (**Shipped reference**).
- `client.perspective`, `client.eye`, `client.mob`, `client.screen`,
  `client.images`, `client.pixel_x/y/w/z`, `client.glide_size`, `client.dir`,
  `client.view`, `client.bounds`, `client.edge_limit`, `client.lazy_eye`,
  `client.virtual_eye`, `show_map`, `show_popup_menus`, `show_verb_panel`,
  `statobj`, `statpanel`, `controlled` vars as documented in `/client/var`.

### 3.7 HUD / `screen_loc` and map controls

Covered in detail in `10-rendering-audio-and-filters.md` §2.9: screen_loc tile/
pixel/direction keywords, borders, `SCREEN_*` extent anchors, secondary maps,
HUD sorting above map, `client.screen`/`client.images`, `PIXEL_SCALE`,
`TILE_BOUND`, and multi-map controls. `screen_loc` is not copied by plain
`appearance` copies, but is copied by `/mutable_appearance`; `vis_contents`
and `images` are not part of plain appearance either.

---

## 4. Gameplay interaction model

### 4.1 Client connection and login lifecycle

- `client/New()` runs when a client connects; `mob/Login()` when a mob is
  assigned/logged in; `mob/Logout()`/`client/Del()` on disconnect. `client.mob`
  links the player; `client.key`/`ckey` identify account; `client.computer_id`,
  `address`, `connection`, `authenticate`, `inactivity`, `IsByondMember`,
  `IsBanned`, `CheckPassport`, `SendPage`, `GetAPI`/`SetAPI` are built-ins.
- Guest logins create `Guest-<number>` keys (`Guest-%u` / `Guest` strings);
  key/Hub login prompts use `@`/`$` commands; login keys stored/encrypted in
  `key.txt` cache with corruption/expiry/certificate diagnostics (**Proven**
  strings/docs 06).
- `client.Topic(href, href_list[], hsrc)` handles `byond://` hyperlinks,
  connection topics, and browser `BYOND.topic`/`byond://` requests. Default
  routes to `hsrc.Topic` when `src` parameter references an object; `href_list`
  is `params2list(href)`. Server validates topic input and object permissions
  (shipped reference; binary strings `Topic`, `Unexpected export parameters`,
  `src` object references).
- `client/Command`, `client/Click/DblClick/Mouse*`, `client/verb` input
  commands work as in doc 11; `client/Stat()` runs periodically for stat panels.
  `client/script` injects client scripts; `client/preload_rsc` controls
  resource preloading; `client/control_freak` restricts user UI/macro behavior;
  `client.color` applies global color unless `NO_CLIENT_COLOR`.
- `client.Export`/`Import`/`AllowUpload`/`browse*`/`output`/`alert`/`input`/
  `win*`/`link`/`file` transfer implement file/resource transfers,
  `browse_rsc`/`browse_text`/`browse_file` action strings (`##action=`),
  and download/upload permission checks (`AllowUpload`, `Upload`, `Download`).

### 4.2 Verbs and commands

- Verbs are procs declared with `verb`; `set name`, `set category` (`default_
  verb_category` fallback), `set desc`, `set hidden`, `set instant` (queue
  bypass), `set src`, `set background`; verbs can be added/removed at runtime via
  atom `verbs` list (like any proc path). Invocation binds `usr` (player mob),
  `src` (object from `set src`), and parses arguments from the typed command
  line using prompt syntax (`as text`, `as num`, `as mob in ...`, `as anything
  in ...`, `as null|...`; defaults; named arguments not allowed in verb input).
  Undefined/inaccessible verbs produce `Unrecognized or inaccessible verb:`,
  `verb ... is not accessible`, `usage:` (binary strings; shipped reference).
- `input()`/`alert()` block the calling proc (sleep) until dialog response;
  `command_text` prefixes typed input; `client.command`/`Command()` proc can
  intercept command text? Shipped reference notes `client.command`? The core
  `client/Command` proc exists in builtins list; `set instant` recommended for
  high-frequency macro/keyboard verbs.
- `client/verb/Command`? Built-in client procs include `Command()`, `Move()`,
  `North/South/East/West/Northeast/Northwest/Southeast/Southwest/Center`,
  `Click/DblClick/MouseDown/Up/Drag/Drop/Entered/Exited/Move/Wheel`, `Stat`,
  `Topic`, `New`, `Del`, `Login/Logout`, `Export/Import`, `AllowUpload`,
  `CheckPassport`, `IsByondMember`, `MeasureText`, `RenderIcon`, `GetAPI/SetAPI`,
  `SendPage`, `SoundQuery` etc (**Proven** builtins strings; shipped reference).
- `usr`/`src`/`args`/`caller`/`callee` semantics and `..()` parent proc call;
  `set background=1` / background procs run without blocking world tick
  (`spawn`, `sleep`, `wait`); `spawn(Delay)` copies proc locals and schedules
  statement; `sleep(ticks)` yields tick; `wait`/`flick` visual effects;
  `animate` described in doc 10.

### 4.3 Stat panels and sorting

- `stat(name, value)` sends lines to current stat panel; `statpanel(panel)`
  switches panel or with name/value appends to named panel; `statpanel(panel)`
  with one argument returns 1 if visible to player. `statobj` defaults to
  client mob; panel tabs and verb panel are displayed in INFO controls or
  classic info pane; `show_verb_panel`, `default_verb_category`, `client.verbs`,
  verb `category`/`hidden` control presentation (**Shipped reference**,
  `DSStat` **Proven** exports).
- Atom `Stat()` and `client.Stat()` callbacks; `suffix` appended after name in
  stat lines; `icon`/`icon_state` shown as icon in stat lists; `small-icons`,
  `show-names` grid options.

### 4.4 Text and display output

Covered in doc 11 §5.7; gameplay-facing details:

- Embedded expressions `"[expr]"`; object interpolation uses `name` and
  `\the`/`\The` article macro; `operator""` overloading controls embedded
  text; document strings `{"..."}` support multiline/unescaped quotes; raw
  strings `@"..."`, `@{"..."}`, `@(DELIM)...DELIM` disable escapes/embedded
  expressions.
- Text macros from binary/help: `\the`, `\The`, `\a`, `\an`, `\A`, `\An`, `\he`,
  `\He`, `\she`, `\She`, `\his`, `\His`, `\him`, `\himself`, `\herself`,
  `\hers`, `\proper`, `\improper`, `\th`, `\s`, `\icon`, `\ref`, `\roman`,
  `\Roman`, `\...` (suppress newline), `\t`, `\n`, `\"`, `\\`, `\<`, `\>`, `\ `
  skip characters, `\xNN`, `\uNNNN`, `\UNNNNNN`; `\ref[obj]` produces object
  references used in topic links; `\icon[obj]` expands to `<IMG CLASS=icon ...>`.
- HTML subset/CSS: tags `B/I/U/FONT/SPAN/DIV/A/IMG/HR/BR/TABLE/TR/TD/...`,
  attributes style/class/color/bgcolor/href/src/icon...; colors named and
  `#RGB`/`#RRGGBB`/`rgba(...)`; entities `&amp; &lt; &gt; &quot; &copy;` and
  `&#N;`/`&#xH;`; CSS attributes incl. font, color, background, text-shadow,
  rgba, etc. (`DMTextPrinter` and style parser symbols **Proven**; exact
  supported subset documented in shipped reference).
- `client.SoundQuery()`, `.sound`, `sound` datum, etc. doc 10.
- Mouse, UI, keyboard doc 11.

### 4.5 JSON, regex, database, generators, vectors, pixlocs

These built-in classes are partly defined in the standard prelude and partly
compiler builtins:

#### JSON

**Proven** constants: `json_encode` flags `JSON_PRETTY_PRINT=1`,
`JSON_ENCODE_STRICT=2`; `json_decode` flags `JSON_STRICT=1`,
`JSON_ALLOW_COMMENTS=2` (default).

- `json_encode(value, flags)`: lists/matrices become JSON arrays; associative
  lists become JSON objects (keys may be non-strings in BYOND; strict JSON
  parsers reject); datums become `"[Value]"`; `NaN`/infinity become
  `{"__number__":"NaN"}`/`Infinity`; BYOND formatting macros are stripped;
  self-referential lists encode repeated reference as `null`; `JSON_PRETTY_PRINT`
  indents colon/comma/items with tabs as described in reference.
- `json_decode` parses JSON; special number literal `{"__number__":"..."}` and
  `__number__` key recognized (strings around `{"__number__":"`, `NaN`,
  `Infinity`, `Expected :`, `Expected comma or }`, `Unterminated object
  literal`, `Unknown value` **Proven**).
- `list2params`/`params2list`, `url_encode`/`url_decode`, `html_encode`/
  `html_decode`, `md5`/`sha1`, `ckey`/`ckeyEx` etc. are builtins.

#### Regex (`/regex`)

**Proven prelude**: vars `name`, `flags`, `_binobj`, `text`, `match`, `group`
(list), `index`, `next`; `New(text, flags)` calls `regex(src,text,flags)`;
`Find`/`Replace`/`Find_char`/`Replace_char` map to `findtext*`/`replacetext*`
with regex datum; macros `REGEX_QUOTE(a)` `regex(a,1)`,
`REGEX_QUOTE_REPLACEMENT(a)` `regex(a,2)`.

- Shipped reference: flags `i` (case-insensitive), `g` (global: advance `next`,
  replace all), `m` (multiline anchors); syntax supports groups `(...)`,
  non-capturing `(?:...)`, backrefs `\1..\9`, `* + ? {n} {n,} {n,m}` with
  non-greedy suffix `?`, escapes `\xNN`, `\uNNNN`, `\UNNNNNN`, classes
  `\d \D \l \L \w \W \s \S`, look-ahead `(?=...)`/`(?!...)`, fixed-length
  look-behind `(?<=...)`/`(?<!...)`, anchors `^ $ \A \Z \b \B`; compile errors
  strings in `byondcore` (`Invalid regex`, `blink`? libregexp messages
  `unmatched ()`, `invalid repeat`, `illegal lookbehind`, etc. are **Proven**).
- `Find(haystack, Start=1, End=0)` sets `text`, `index`, `match`, `group`,
  `next`; returns position/0. `Replace` supports replacement text `$0/$&`
  whole match, `$1..$9` groups, ``$` `` prefix, `$'` suffix, `$$` literal `$`, or
  a replacement proc receiving match + groups and returning replacement text
  (**Shipped reference**).
- libc-style regex implementation strings in binary (`regcomp` errors, POSIX
  regex engine) confirm the compiled engine; byte positions like other text
  procs, `_char` variants.

#### Database (`/database`, `/database/query`)

**Proven prelude** interface flags:
`DATABASE_OPEN=0`, `DATABASE_CLOSE=1`, `DATABASE_ERROR_CODE=2`,
`DATABASE_ERROR=3`, `DATABASE_QUERY_CLEAR=4`, `DATABASE_QUERY_ADD=5`,
`DATABASE_QUERY_EXEC=8`, `DATABASE_QUERY_NEXT=9`,
`DATABASE_QUERY_ABORT=10`, `DATABASE_QUERY_RESET=11`,
`DATABASE_QUERY_ROWS_AFFECTED=12`, `DATABASE_ROW_COLUMN_NAMES=16`,
`DATABASE_ROW_COLUMN_VALUE=17`, `DATABASE_ROW_LIST=18`.

- `/database` (`_binobj` wrapper): `New(filename)` optionally Open, `Open`,
  `Close`, `Error()`, `ErrorMsg()`, nested `query` datum with `database`
  reference, `New(query)`, `Open`, `Clear`, `Add`, `Execute(database)`,
  `NextRow`, `RowsAffected`, `Close`, `Reset`, `Columns(column)`,
  `GetColumn(column)`, `GetRowData()`.
- `Columns`/`GetColumn` accept 1-based numeric index (prelude subtracts 1) or
  column name; `GetRowData` returns row list; queries can be multi-statement
  text or list of SQL strings; `Execute` accepts a database object or path.
  Underlying engine is embedded SQLite 3 (`sqlite_*`, SQL error messages, WAL
  journal pragma; doc 02/06) plus host hub SQLite tables. SQL injection
  prevention is game code's responsibility (not automatic quoting except
  `world.GetConfig` etc.); `/database` is a DM wrapper around SQLite.

#### Generators (`/generator`)

Covered in doc 10 §4.2; prelude defines wrapper operators and `Rand()`;
compiler builtin `generator(type, a, b, rand=0)`/`make_generator` returns
`_binobj`; type strings `num`, `vector`, `box`, `color`, `circle`, `sphere`,
`square`, `cube`; distributions `UNIFORM_RAND=0`, `NORMAL_RAND=1`,
`LINEAR_RAND=2`, `SQUARE_RAND=3`; errors `unknown generator type %s`,
`bad generator parameters`, `number required for 2nd argument`.

#### Vectors and pixlocs

**Shipped reference** + binary classes `DungVec3`, `CartesianPoint`,
`PixBits`, `PixelPoint` etc. `/vector` has `x,y,z`, `len` (2 or 3), `size`
(magnitude; settable to normalize), arithmetic operators, `Cross`, `Dot`,
`Interpolate`, `Normalize`, `Turn`; `min/max/clamp/round/floor/ceil/trunc/
fract` work on vectors. `/pixloc` value object described §3.1. Both are
compiler builtins (`vector(...)`, `pixloc(...)`) and support string conversion
errors (`bad vector string`, `bad vector size`, `bad pixloc`).

#### Lists

**Shipped reference**; binary errors/strings: `list index out of bounds`,
`cannot append to list`, `wrong type of value for list`, `bad index`,
`cannot read from list`, `illegal value`, `cannot write to indexed value in
this type of list`, `special list may not be cut`, `special list may not be
spliced`, `swap not allowed for this list`, `insert not allowed for this list`,
`length of strict associative list can only be set to 0`. Built-in list procs
(`Add`, `Remove`, `Find`, `Copy`, `Cut`, `Splice`, `Join`, `Insert`, `Swap`,
`Sort`, `Resize`, `Shuffle`?) appear in `list/proc` reference; binary strings
include `Splice`, `Swap`, `Insert`, `Copy`, `Cut`, `Remove`, `Add`, `Find`,
`Join` builtins; `values_sum`, `values_product`, `values_dot`,
`values_cut_under`, `values_cut_over` handle associative/vector values.
`for(x in list)`/`for(i=1, i<=len, i++)`; list len/resize semantics; `in`
operator; `&`/`|`/`^` bit/merge? Reference documents list operators (`+`, `+=`,
`-`, `-=`, `|`, `|=`, `&`, `&=`, `^`, `^=`).

---

## 5. Savefiles (`/savefile`)

### 5.1 Logical model

**Proven** `Sfile.cpp` strings + shipped reference:

- A savefile is one file containing an internal hierarchical directory tree
  ("database directories") with a current directory `cd`, child names in
  `dir`, current buffer, `eof`, `name`, `byond_version`, `byond_build`.
  Path notation `/Dir1/Dir2`, relative paths, `.` and `..`; setting `cd` resets
  read/write cursor to buffer start. Assigning a path (`F["Path"]`) reads/
  writes the first value (or overwrites) in that buffer.
- `<<` / `>>` serialization supports numbers, strings, files, lists, datums,
  atoms (type + loc), nested savefiles (returned as resource cache data, must
  be re-opened as temp savefile), and shared object references. Objects get a
  separate directory with a `"type"` buffer and call `Write()`/`Read()` hooks;
  repeated references to the same object within one write operation emit
  references instead of duplicating (prevents duplicates/infinite cycles).
  Turf locations are recorded; other objects must be repositioned in `Read()`.
- Overlays/underlays save as combined icon data (can be stripped/rebuilt in
  `Read()`), `tmp` vars are excluded, `issaved` checks; `verb` lists are not
  automatically saved.
- Versioning: `savefile.byond_version`/`byond_build` limit features written
  for older BYOND versions; default 0 = no limit; worlds compiled before 515
  default to 514. Errors on version/build/header mismatch:
  `Savefile is corrupt or server is out of date!`, `savefile reports
  version/build`, `Savefile version is too old!`.

### 5.2 Concurrency, safety, corruption recovery

**Proven** strings/binaries:

- `Lock(timeout)`/`Unlock()` explicit exclusive locks (open by another world
  blocks locking; timeout 0 fails/crashes default, `-1` waits forever); writes
  auto-lock; `new/savefile(name, timeout)` waits/returns empty name on failure.
  Strings `Removal of locked savefile path`, `Cannot write to '%s': file is in
  use`, `Attempt to access locked savefile path`, `Savefile directory out of
  place!`.
- Corrupt file validation checks: `Writing invalid root`, `Writing self-parent`,
  `Creating circular file node %u`, `Creating invalid root node`, `Infinite
  savefile loop`, `Duplicate file node`, `Circular node`, `Savefile root has
  invalid parent`, `No root found`, `Circular serial object pointer`,
  `error reading file node`, `error writing file node`, `savefile is full`,
  `Error: saved object reference cannot be resolved (%u)`.
- Auto-recovery: on corrupt/old savefile, writes backups `%.*s_bad_%.3d.sav`
  and `%.*s_bad_%.3d.txt` via `_dms_export_text` / `ExportText`, warns
  `Backed up old savefile as '%s'...`, can abort restoration; orphaned
  savefile buffers export to `_lost.txt` (`//Orphan savefile buffer '%s' found
  on`, `//End of exported data.`); recovery can be disabled after too many bad
  files.
- `ExportText(path=cd, file)` produces DM-like human-readable text (strings/
  numbers/objects/appearance/file data with `filedata("name=...;ext=...;
  length=%u;crc32=0x%x;encoding=base64")` blocks); `ImportText(path, source)`
  parses from text string/file; `Flush()`, `Lock()`, `Unlock()`, `New()` procs.
- `savefile` text parser errors in binary: `Failed to parse savefile text at
  line %u`, `bad checksum in base64 parser`, `expecting %s`, `duplicate
  directory name`, `index out of bounds`, etc.

### 5.3 File/cache interactions

- Savefile names can be double-quoted external files, single-quoted resource
  cache files (copied to temp so modifications are temporary), or omitted
  (temporary file destroyed on close/GC).
- `ReadCacheItem`/`WriteCacheItem` share the cache layer with `.rsc`/icon/
  sound cache; CRC mismatch/failed cache writes produce specific warnings.
- `world.Import`/`client.Import`/`client.Export` can transfer savefiles/
  files; `Savefile` files have versioned binary containers (savefile header
  version/build checks in `Sfile.cpp`).

---

## 6. Built-in datums and prelude definitions

The embedded prelude (`appendices/dm-standard-prelude.txt`) is the authoritative
source for prelude-defined datums/macros. Summary of each:

### 6.1 `/sound`

Prelude vars/defaults and methods `New`, `operator:=`, `RscFile()`; fields
listed in doc 10 §6.2. `_dm_interface = _DM_datum|_DM_sound|_DM_RscFile`.
`New` wraps single file via `fcopy_rsc`, allows list of files; copy operator
deep-copies list vars; `RscFile()` returns file.

### 6.2 `/icon`

Prelude methods listed in doc 10 §5.2; `_dm_interface =
_DM_datum|_DM_Icon|_DM_RscFile`; `New` calls `_dm_new_icon(icon,state,dir,
frame,moving)`; `operator:=`; `Icon()`, `RscFile()`, `IconStates`, `Turn`,
`Flip`, `Shift`, `SetIntensity`, `Blend`, `SwapColor`, `DrawBox`, `Insert`,
`MapColors` (multiple arities), `Scale`, `Crop`, `GetPixel`, `Width`, `Height`,
`Size` (DM_VERSION >= 516). Blend op constants 0..6.

### 6.3 `/matrix`

Prelude vars `a=1,b=0,c=0,d=0,e=1,f=0`; `_dm_interface =
_DM_datum|_DM_Matrix`; `New(m)` accepts 6 direct values or copies/multiplies
via `matrix(src,m,MATRIX_COPY|MATRIX_MODIFY)`; operators/methods `Multiply`,
`Add`, `Subtract`, `Invert`, `Turn`, `Scale`, `Translate`, `Interpolate`;
matrix op constants `MATRIX_COPY=0`, `MATRIX_MULTIPLY=1`, `MATRIX_ADD=2`,
`MATRIX_SUBTRACT=3`, `MATRIX_INVERT=4`, `MATRIX_ROTATE=5`, `MATRIX_SCALE=6`,
`MATRIX_TRANSLATE=7`, `MATRIX_INTERPOLATE=8`, `MATRIX_MODIFY=128`.
`matrix()` builtin supports shortcuts `matrix(x,y,MATRIX_SCALE)`,
`matrix(angle,MATRIX_ROTATE)`, `matrix(x,y,MATRIX_TRANSLATE)`; rotation
clockwise degrees; column-major 6 values.

### 6.4 `/database` and `/database/query`

Prelude definitions and database operation constants listed §4.5; wrapper
`_binobj`; `query` is nested under `/database`; `New(query)` allows
`args` list; `Execute` coerces non-database path via `new(database)`;
`Columns`/`GetColumn` subtract 1 from numeric index. Backed by embedded SQLite.

### 6.5 `/regex`

Prelude vars/methods §4.5; `REGEX_QUOTE` / `REGEX_QUOTE_REPLACEMENT` macros map
to `regex(a,1)`/`regex(a,2)`.

### 6.6 `/generator`

Prelude `_binobj` wrapper, `New(type,a,b,rand=0)` calls `make_generator(type,
rand,a,b)`, `Rand()`, arithmetic/compound/turn operators. Error strings
`unknown generator type %s`, `bad generator parameters`.

### 6.7 `/particles`

Prelude vars/defaults listed doc 10 §4.1. `Particle`/`ParticleSetData`
support types exported from `byondcore`. Client-side simulation.

### 6.8 `/dm_filter`

Dummy datum declaring allowable filter vars `x, y, size, offset, color, alpha,
flags, repeat, falloff, radius, space, icon, render_source`; filter constants
`WAVE_SIDEWAYS=1`, `WAVE_BOUNDED=2`, `MASK_INVERSE=1`, `MASK_SWAP=2`,
`OUTLINE_SHARP=1`, `OUTLINE_SQUARE=2`, `FILTER_OVERLAY=1`,
`FILTER_UNDERLAY=2`, `FILTER_COLOR_RGB/HSV/HSL/HCY=0..3`; color space constants
`COLORSPACE_RGB/HSV/HSL/HCY=0..3`; `filter()` builtin creates abstract filter;
`atom.filters` stores attached copies (doc 10 §3).

### 6.9 `/exception` and other types

`/exception` vars `name`, `desc`, `file`, `line`; `New(name,file,line)`; macro
`EXCEPTION(m)` = `new/exception((m),__FILE__,__LINE__)`. `world/Error(exception)`
is called for uncaught runtime errors/throws. `/image` and
`/mutable_appearance` are built-in atomic/image subtype objects (doc 10 §5.3);
`/list`, `/alist`, `/savefile`, `/pixloc`, `/vector`, `/client`, `/world`,
`/atom` etc. are built-in compiler types.

### 6.10 Prelude constants catalog

See [`appendices/dm-constants.md`](appendices/dm-constants.md) for the complete
grouped constant list from the prelude (@`NORTH`/sight/movement/layers/maps/
gliding/appearance/mouse/control/sound/icon/matrix/animation/blend/vis/
database/filter/color/profile/generator/JSON`), including both `#define` macros
and legacy `var/const` copies.

---

## 7. Tooling, extension, and runtime diagnostics

### 7.1 BYONDAPI and external calls

- `call_ext()` / `load_ext()` call functions in external DLLs; BYONDAPI C ABI
  exposes `CByondValue`, value getters/setters, list APIs, var read/write,
  proc calls, object creation, string table, `Byond_GetAPI`/`SetAPI`, and
  reference counting (`08-byondapi-extension-abi.md`). Safety mode must allow
  the DLL (`trusted` or `trusted.txt`).
- `call_ext() for external libraries has been deprecated; Use call_ext()
  instead` (old `call()` external syntax warning **Proven**); `call_ext() must
  be used for external calls`, `library call must use a constant library name
  or call_ext()`, `%s is not an external library`, `%s is not an external
  function` are runtime compiler/VM errors.
- `World.Export`/HTTP and `world.Topic` integrate with external services;
  `world.GetConfig/SetConfig` access shared configuration; `shell()` disabled
  under safe/ultrasafe.

### 7.2 Profiling and memory

- `world.Profile` constants; server/client profiling exports (`RequestServer
  Profile`, `RequestClientProfile`, `EnableClientProfile`, `ResetClientProfile`,
  `AddToClientProfile`, `NetworkProfileResults`); profile reports format in
  binary strings; `world.cpu`, `world.tick_usage`, `world.map_cpu` expose
  timing. Memory report server command `memory` / `Server mem usage:` lists
  prototypes/objects/lists/procs/strings; `DungClient::ClientUsingMemory`
  tracks client memory.
- `trace.txt` crash/network tracing (`-trace`, `.trace client`), `dd.exe`
  `dbghelp` stack walking, `DebugIO_Event`; `world.Error`/exception datum.
- Crash/loop strings: `runtime error: %s`, `Maximum recursion level reached
  (perhaps there is an infinite loop).`, `To avoid this safety check, set
  world.loop_checks=0.`, `Infinite loop suspected--switching proc to
  background.`, `If it is not an infinite loop, either do 'set background=1'
  or set world.loop_checks=0.`

### 7.3 Version/build compatibility checks

- **Proven** constants: `DM_VERSION` 516, `DM_BUILD` 1692; world `.dmb` `"world
  bin v516"`, `"min compatibility v514 468"`; protocol feature thresholds
  347/413/421/433/455/475/516; savefile `byond_version`/`byond_build`; compiler
  `#pragma compatibility` checks `feature requires version %u but #pragma
  compatibility is set to %u`; old/newer server and client incompatibility
  messages; `TILED_ICON_MAP` recommendation for projects pre-455.

---

## 8. Evidence summary and unknowns

**Proven**:

- Full prelude text, constants, default values, macro definitions, built-in
  datum methods (`sound`, `icon`, `matrix`, `database`, `regex`, `generator`,
  `particles`, `dm_filter`, `exception`, `ASSERT`, `EXCEPTION`, `REGEX_QUOTE`).
- Exact map format/movement/layer/plane/mouse/sound/icon/matrix/animation/
  filter/database/profile/generator/JSON constant values.
- `DungServer`/`DungClient`/`DungBuilder` exports, error strings, server tick
  phase labels, savefile corruption/recovery strings, safety messages,
  `world.Profile` constants/report strings, compiler/VM error/warning catalog.
- Embedded SQLite engine / SQL queries (doc 02/06).
- Protocol bootstrap and server/client loop behavior observed live
  (`04`, `05`, `09`).

**Shipped reference**:

- Movement call ordering, slide vs jump rules, default Enter/Exit/Cross/
  Uncross behavior, group/mob swap rules, gliding rules, view/perspective/
  sight semantics, world/verbs/stat/input/Topic/savefile/JSON/regex/database/
  generator/vector/pixloc behavior.

**Unknown / not traced**:

- Exact bytecode format and full VM instruction semantics beyond the compiler
  opcode/error strings and BYONDAPI-facing runtime; not needed for behavioral
  spec but not fully decoded.
- Exact implementation split between `byondcore` SQLite proxy and remote hub
  SQL for every `world.GetConfig` space; safety prompt timing.
- Full `world.Tick()` vs `world/New()` exact invocation cadence relative to
  internal server tick stages (labels proven; ordering inferred).
