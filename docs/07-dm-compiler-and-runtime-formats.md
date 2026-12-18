# 07 — DM compiler, runtime and file formats

## 1. Toolchain roles

```text
.dme / .dmm / .dmf / .dms / resource files
        │  dm.exe (console) or Dream Maker IDE (dreammaker.exe)
        ▼
   DungBuilder (byondcore)
     ├─ lexer/parser: builder/dmlex.cpp, builder/dmpp.cpp
     ├─ object tree / map-pop DB / resource DB
     └─ SaveDMP / SaveDB / UpdateDB / SaveDB resources
        ▼
   .dmb (world binary) + .rsc (resource container)
        │  hosted by dd.exe / dreamdaemon.exe (DungServer)
        ▼
   network stream to Dream Seeker (DungClient/Cmsg/Cthing/Ctick)
```

## 2. `dm.exe` compiler CLI (proven from strings)

```text
DM compiler version 516.1692

dm.exe [options] sourcefile[.dme]
  -clean                clean compile
  -h                    view help
  -l                    list all included source files
  -o                    show the DM object tree
  -code_tree            show the code tree
  -max_errors N         show at most N errors (default 10000; 0 for no max)
  -full_paths           show full file path in error/warning messages
  -verbose              show verbose output during compile
  -D<name>[=value]      set a #define macro
  -dump_map             dump map
  -ignore <warning(s)>  ignore warning type
  -warn <warning(s)>    enable warning type
  -error <warning(s)>   elevate warning to error
  -h, -l, -o, -code_tree are visible in output
```

Compiler output messages include:
```text
loading %s
saving %s.dmb
%s - %ld error%s, %ld warning%s (%s)%s
Total time: %u:%02u
```
and progress states `Initializing`, `... %c Parsing`, `Generation`.
Warnings/errors support `(max count reached)`, `Source Files:`, `[%s:%u]`, and
`#pragma`/`#include` diagnostics (`#included file '%s' does not exist: removing`,
`Bad #define in command line: %s`, `#pragma compatibility` rules).

## 3. `DungBuilder` architecture (101 exports)

`DungBuilder` is the compiler/map/resource backend shared by `dm.exe` and Dream Maker:

### Compilation pipeline methods
`LoadDMP`, `SaveDMP`, `LoadDB`, `SaveDB`, `GenDB`, `UpdateDB`, `ProgressDB`,
`GetErrDB`, `GetErrorCounts`, `GetInfoDB`, `GetHaltDB`, `SetErrDB`, `SetHaltDB`,
`SetCleanCompileFlag`, `SetReleaseFlag`, `SetVerboseFlag`, `SetVerbosePathFlag`,
`SetWarnFlags`, `SetWarningLevel`, `ClearDB`, `MakeIncludeFile`,
`AddCommandLineMacro`, `GetSourceFileList`, `LocateSourceFileHubPackage`,
`ImportResources(name, dir)`.

### Object/map-pop query API (virtual interface used by IDE/compiler)
`GetMapFormat`/`SetMapFormat`, `GetMapIconSize`/`SetMapIconSize`,
`GetMovementMode`/`SetMovementMode`, `PathToMapPop`, `StrToMapPop`,
`IconMapPopFromFile`, `IconMapPopFromMapPop`, `GetTempPop`, `TempPopToPerm`,
`MapPopSetPixels`/`MapPopResetPixels`, plus typed getters:
`GetMapPopName`, `GetMapPopType`, `GetMapPopTypeStr`, `GetMapPopIDir`,
`GetMapPopBaseType`, `GetMapPopRefType`, `GetMapPopDir`, `GetMapPopIcon`,
`GetMapPopIconState`, `GetMapPopIconOffsets`, `GetMapPopPixelOffsets`,
`GetMapPopStepOffsets`, `GetMapPopLayer`, `GetMapPopPlane`, `GetMapPopOpacity`,
`GetMapPopAlpha`, `GetMapPopDensity`, `GetMapPopColor`, `GetMapPopColorMatrix`,
`GetMapPopFilters`, `GetMapPopTransform`, `GetMapPopBlendMode`,
`GetMapPopAppearanceFlags`, `GetMapPopLighting`, `GetMapPopOverlays`,
`GetMapPopSiblings`, `GetMapPopTag`, `GetMapPopText`, `EditMapPopVar`,
`EditMapPopPopVar`, `EditMapPopPopListVar`, `CompileMapPopEditBuf`,
`FreeMapPopEditBuf`, `VarEditBuf`/`MapPopEditBuf` structures.

### Resource tree probing (IDE/map editor)
`ProbeCd`, `ProbeCdRoot`, `ProbeCdParent`, `ProbeCdChild`, `ProbeGetChildCount`,
`ProbeGetInfo` (`NodeInfo`), `ProbeGetLink`, `ProbeGetName`, `ProbeGetPath`,
`ProbeGetPathId`, `ProbeGetRhs`, `TouchRoot`, `GotoRoot`, `GetRoot`,
`GetResourceDirs`, `FreeResourceDirs`, `LookupCache`, `LookupCacheByCRC`.
Cache lookup by CRC underpins `.rsc` resource deduplication:
`Resource conflict: files %s and %s have the same CRC!`.

### Virtual callbacks implemented by IDE/front-end
`DebugIO_Event`, `GetMapFormat`, `GetMapIconSize`, `SetMapFormat`,
`SetMapIconSize`, `GetMovementMode`, `SetMovementMode` (base implementations in
`byondcore`; `dreammaker.exe` overrides UI bits).

## 4. DM language runtime model recovered from API/strings

The runtime executes compiled DM with:
- **Value representation** (`CByondValue`, 8 bytes):
  `u8 type` (null/num/str/list/ref types), 3 bytes padding, and a 4-byte union
  (`float num` or `u32 ref`). See `08-byondapi-extension-abi.md`.
- **Reference types**: objects/atoms/datums use 4-byte reference IDs; strings use
  4-byte string-table IDs (`Byond_GetStrId`/`AddGetStrId`, `NONE=0xffff`).
- **Lists**: dense and associative (`Byond_ReadList`/`ReadListAssoc`), multidimensional
  lists (`Byond_CreateDimensionalList`), in-place writes/removals.
- **Atom geometry**: `CByondXYZ` (`x,y,z` signed 16-bit + padding), `CByondPixLoc`
  (`float x,y`, `s16 z`, padding), `Byond_Block`, `Byond_XYZ`, `Byond_PixLoc`,
  `Byond_BoundPixLoc`; pixel coordinate systems and `step_size`/`icon_size`/`tick_lag`.
- **Object creation/calls**: `Byond_New`, `Byond_NewArglist`, `Byond_CallProc*`,
  `Byond_CallGlobalProc*`, `Byond_LocateIn`, `Byond_LocateXYZ`, `Byond_Length`,
  `Byond_ToString`, `Byond_Refcount`, `Byond_TestRef`.
- **Scheduling/tick**: `tick_lag`, `tick_usage`, `TimeLib`, `fps`, `world.sleep_off`,
  `world.loop_checks`, CPU/backlog accounting; server ticker speed and sleep ticks are
  exposed via `DungServer`.
- **Particles**: DM particle vars embedded in strings (`x,y,size,offset,color,alpha,
  flags,repeat,falloff,radius,space,icon,render_source`, `drift`, `friction`, `scale`,
  `grow`, `spawning`) and runtime classes `Particle`, `ParticleSetData`.
- **Savefiles**:
  - versioned binary/text savefiles with `version`, `build`, `schema_version`,
    `savefile is corrupt...` recovery messages, `_dms_export_text` auto-recovery,
    locked/out-of-place directory checks, parent/self-cycle validation.
- **Map formats** (strings): `TOPDOWN_MAP = 0`, `ISOMETRIC_MAP = 1`, `SIDE_MAP`,
  `TILED_ICON_MAP = 32768`, `TOPDOWN_LAYER = 10000`.

## 5. File formats (observed + strings)

### 5.1 `.dmb` world binary
Observed header of a minimal compiled world (`test.dmb`, 15,358 bytes):

```text
offset 0x00: "world bin v516\n"
             "min compatibility v514 468\n"
             then binary section/table data
```

Format strings in `byondcore`:
`world bin v%u`, `min compatibility v%u`, `min compatibility v%u %u`,
`corrupt headers in world file`, `corrupt map data in world file`,
`corrupt world file`, `world file from newer version is incompatible with this server`,
`world file from older version is incompatible with this server`,
`Error: server is out of date (world compiled for at least version %u).` and
`executor options in world file are incorrect`.

`Byond_GetDMBVersion()` returns the DMB format version (`516` for this build).
DreamDaemon validates world binary version and compatibility against its own version.

### 5.2 `.rsc` resource container
Resource files are indexed by CRC and name (`LookupCacheByCRC`, `Resource conflict`,
`file found only in .rsc`). Special variants `.dyn.rsc`, `.flash.rsc`, `http_cache.rsc`,
`byond.rsc`, `buggy.rsc`. Resource contents include DMI icons, sounds (Ogg/Vorbis),
HTML/CSS/JS and other files referenced by DM code; `ImportResources` adds directory
contents into the container; duplicates by CRC are collapsed with a warning.

### 5.3 `.dmi` icon format
Icon files are identified by text markers:
```text
# BEGIN DMI
version = 4.0
width = ...
height = ...
state = "..."
  dirs = ...
  frame = ...
# END DMI
```
Support exists for DMI v3 and v4 conversion (`DMI (v3) to DMI (v4)` warning);
`DMIcon` stores frames/states/graphics and performs transforms and color operations.

### 5.4 `.dmf` skin / interface format
XML-like skin description generated/read by `IWindow`/`IFace` (`FormatXML`,
`FormatXMLBody`, `Read`, `Write`): windows, panes, tabs, output/input/grid/map/browser
elements; `cfg/byond.dmf` is the default skin. Runtime variables include
`skin_version`, `defaultSkin`, `window`, `pane`, `command`, colors/fonts/macros.

### 5.5 `.dms` script/macro files
DM-like scripts loaded by client (`LoadDefaultScript`, `telnet.dms`, `irc.dms`,
`byond.dms`) with `#define`, `STYLE`/text, `alias`, `macro`, `command_text`, etc.

### 5.6 `.dmm` / `.dmp` maps
Dream Maker map files (`.dmm`) and map-pop data (`.dmp`) store tile/object placements
and map-pop definitions queried/edited via `DungBuilder` map-pop APIs. `-dump_map`
exists in the compiler CLI.

## 6. Version/compatibility constants observed

| Constant | Value | Meaning |
|---|---:|---|
| DMB magic version | `516` | `world bin v516`, `Byond_GetDMBVersion` |
| Minimum compatibility in `test.dmb` | `514`, `468` | `min compatibility v514 468` |
| Client handshake version | `516` (`0x204`) | BYOND major version |
| Client handshake floor | `276` (`0x114`) | client compatibility floor |
| Client build | `1692` (`0x69c`) | build number |
| Server handshake version | `516` | server major version |
| Server handshake floor | `490` (`0x1ea`) | server compatibility floor |
| Protocol feature thresholds | `347 (0x15b)`, `413 (0x19d)`, `421 (0x1a5)`, `433 (0x1b1)`, `455 (0x1c7)`, `475 (0x1db)`, `516 (0x204)` | checked by `clink.cpp`/handshake |
| Sequence multiplier / modulus | `0x43d4` / `0xfff1` | LCG sequence advance for protocol ≥413 |
| Max compressed msg | `0x100000` / `0x1000000` | 1 MiB / 16 MiB limits in decoders |
| Transfer page size | `0x7fe00` (524,288) | file/resource transfer chunk |
