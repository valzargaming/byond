# 08 — BYONDAPI extension ABI

The installer ships `byondapi/byondapi.h` (API version 516.1674),
`byondapi_cpp_wrappers.{h,cpp}`, and `byondapi.lib`. All `Byond_*`/`ByondValue_*`
functions are exported from `byondcore.dll` (`libbyond.so` on Linux builds).

## 1. Calling convention and naming

From `byondapi.h`:

- External libraries are loaded with `call_ext("lib", "symbol")` or
  `load_ext("lib", "symbol")` from DM.
- Prefix selection:
  - `byond:` — BYONDAPI C calling convention (CDECL) with signature
    `CByondValue fn(u4c n, CByondValue v[])`;
  - `@` — STDCALL variant;
  - `byond,await:` — asynchronous form taking an extra final
    `CByondValue waiting_proc`; the proc sleeps until the library calls
    `Byond_Return(&waiting_proc, &retval)`.
- On Windows, `u4c` is `unsigned long` (32-bit); on LP64 Linux it is `unsigned int`.
  `s4c` is the signed counterpart; `u2c`/`s2c` 16-bit, `u1c`/`s1c` 8-bit,
  `u8c`/`s8c` 64-bit.

## 2. Value representation

```c
typedef u1c ByondValueType;
union ByondValueData { u4c ref; float num; };

struct CByondValue {
    ByondValueType type;   // 1-byte intrinsic data type
    u1c junk1, junk2, junk3; // padding to 4 bytes
    ByondValueData data;   // 4-byte ref ID or float
};                         // total 8 bytes
```

Additional structs:

```c
struct CByondXYZ { s2c x, y, z; s2c junk; };           // 8 bytes
struct CByondPixLoc { float x, y; s2c z; s2c junk; };  // 12 bytes
typedef CByondValue (*ByondCallback)(void *);
```

Reference counts (`REFERENCE COUNTING` in header):
- Calls on the main thread produce temporary references with a proper count.
- Calls from other threads always produce persistent references that must be released
  with `Byond_DecRef`; `Byond_ThreadSync` always creates persistent references.
- API 516.1674 abolished temporary references? (Header notes all references are
  persistent from 516.1674; the C++ `ByondValue` wrapper attaches a reference without
  incref in its `CByondValue` constructor.)
- `Byond_LastError(char *buf, u4c *buflen)` returns bool and required buffer length;
  no longer returns a raw `char*` (since 516.1674).
- `Byond_ThreadSync(callback, data, block=false)` marshals onto the main thread;
  callbacks on the main thread still create persistent references.
- Most operations block if called off the main thread unless noted; `Byond_GetStrId`,
  `Byond_AddGetStrId`, `Byond_SetStr`, proc/world mutations etc. synchronize.

## 3. Function groups (from header)

### Errors/version
`Byond_LastError`, `Byond_SetLastError`, `Byond_GetVersion(u4c *version, u4c *build)`,
`Byond_GetDMBVersion`.

### Value accessors/constructors
`ByondValue_Clear`, `ByondValue_Type`, `ByondValue_IsNull`, `IsNum`, `IsStr`, `IsList`,
`IsTrue`, `IsType`, `GetNum` (NaN if not numeric), `GetRef`, `SetNum`, `SetStr`,
`SetStrId`, `SetRef`, `Equals`, `Equiv` (`~=`), `IncRef`, `DecRef`, `TestRef`,
`Refcount`.

### Strings/threading
`Byond_ThreadSync`, `Byond_GetStrId` (no insert; `NONE` if missing),
`Byond_AddGetStrId` (inserts; reference-counted).

### Variables/lists/pointers
`Byond_ReadVar`, `Byond_ReadVarByStrId`, `Byond_WriteVar`, `Byond_WriteVarByStrId`,
`Byond_CreateList`, `Byond_CreateListLen`, `Byond_CreateDimensionalList`,
`Byond_ReadList`, `Byond_ReadListAssoc`, `Byond_WriteList`, `Byond_ReadListIndex`,
`Byond_WriteListIndex`, `Byond_ListRemove`, `Byond_ReadPointer`, `Byond_WritePointer`.

### Calls / values / world queries
`Byond_CallProc`, `Byond_CallProcByStrId`, `Byond_CallGlobalProc`,
`Byond_CallGlobalProcByStrId` (proc calls use `waitfor=0`; sleep returns immediately),
`Byond_ToString`, `Byond_Return`, `Byond_Block`, `Byond_Length`, `Byond_LocateIn`,
`Byond_LocateXYZ`, `Byond_New`, `Byond_NewArglist`, `Byond_XYZ`, `Byond_PixLoc`,
`Byond_BoundPixLoc`, `Byond_CRASH`.

`Byond_CallGlobalProc*` requires the result `CByondValue` to be initialized first.
`Byond_Refcount`/`Byond_ToString` output buffers can be queried for required length.

## 4. `CByondValue` C++ wrapper semantics (from `byondapi_cpp_wrappers.h`)

- `ByondValue` wraps `CByondValue` 1:1; `Attach()` takes ownership without incref,
  `Assign()` increfs, `Detach()` clears wrapper without decref and returns value.
- `ByondValueResult` auto-detaches a returned `ByondValue` so the C ABI returns a raw
  `CByondValue`; caller (BYOND) owns cleanup.
- Throwing is opt-in via `CatchingByondExceptions`/thread-local
  `byondExceptionHandler`; otherwise failures return false/throw `ByondExtException`
  only when configured.

## 5. Exported addresses in `byondcore.dll` (RVA, ImageBase 0x10000000)

| Function | RVA | Function | RVA |
|---|---:|---|---:|
| `ByondValue_Clear` | 0x00237060 | `Byond_GetVersion` | 0x00238e00 |
| `ByondValue_DecRef` | 0x00237080 | `Byond_LastError` | 0x00238e20 |
| `ByondValue_Equals` | 0x002371e0 | `Byond_Length` | 0x00238ef0 |
| `ByondValue_Equiv` | 0x00237220 | `Byond_ListRemove` | 0x00239140 |
| `ByondValue_GetNum` | 0x002373d0 | `Byond_LocateIn` | 0x00239370 |
| `ByondValue_GetRef` | 0x00237400 | `Byond_LocateXYZ` | 0x00239550 |
| `ByondValue_IncRef` | 0x00237420 | `Byond_New` | 0x00239680 |
| `ByondValue_IsList` | 0x002374c0 | `Byond_NewArglist` | 0x002399c0 |
| `ByondValue_IsNull` | 0x00237630 | `Byond_PixLoc` | 0x00239c00 |
| `ByondValue_IsNum` | 0x00237640 | `Byond_ReadList` | 0x00239e10 |
| `ByondValue_IsStr` | 0x00237650 | `Byond_ReadListAssoc` | 0x0023a270 |
| `ByondValue_IsTrue` | 0x00237660 | `Byond_ReadListIndex` | 0x0023a900 |
| `ByondValue_IsType` | 0x002376a0 | `Byond_ReadPointer` | 0x0023ac20 |
| `ByondValue_SetNum` | 0x00237800 | `Byond_ReadVar` | 0x0023aea0 |
| `ByondValue_SetRef` | 0x00237820 | `Byond_ReadVarByStrId` | 0x0023af90 |
| `ByondValue_SetStr` | 0x00237840 | `Byond_Refcount` | 0x0023b220 |
| `ByondValue_SetStrId` | 0x00237860 | `Byond_Return` | 0x0023b460 |
| `ByondValue_Type` | 0x00237880 | `Byond_SetLastError` | 0x0023b5e0 |
| `Byond_AddGetStrId` | 0x00237890 | `Byond_TestRef` | 0x0023b650 |
| `Byond_Block` | 0x002379a0 | `Byond_ThreadSync` | 0x0023b760 |
| `Byond_BoundPixLoc` | 0x00237b50 | `Byond_ToString` | 0x0023b8f0 |
| `Byond_CRASH` | 0x00237ea0 | `Byond_WriteList` | 0x0023bc20 |
| `Byond_CallGlobalProc` | 0x00237f30 | `Byond_WriteListIndex` | 0x0023bf90 |
| `Byond_CallGlobalProcByStrId` | 0x00238050 | `Byond_WritePointer` | 0x0023c280 |
| `Byond_CallProc` | 0x00238390 | `Byond_WriteVar` | 0x0023c4e0 |
| `Byond_CallProcByStrId` | 0x00238490 | `Byond_WriteVarByStrId` | 0x0023c5d0 |
| `Byond_CreateDimensionalList` | 0x002387f0 | `Byond_XYZ` | 0x0023c800 |
| `Byond_CreateList` | 0x00238a60 | `Byond_CreateListLen` | 0x00238a80 |
| `Byond_GetDMBVersion` | 0x00238d20 | `Byond_GetStrId` | 0x00238d30 |

## 6. Sample extension contract (bundled sample)

`sample/main.cpp` shows the canonical add-numbers extension:

```cpp
extern "C" BYOND_EXPORT CByondValue AddNumbers(u4c n, ByondValue v[]) {
    float total = 0;
    for (u4c i = 0; i < n; ++i)
        if (v[i].IsNum()) total += v[i].GetNum();
    return ByondValue(total).Detach(); // caller owns the returned CByondValue
}
```

Invocation from DM: `world << call_ext("byondapi_sample", "byond:AddNumbers")(1, 2, 3)`.

External DLL loading is governed by the server/client security mode: in `safe` mode,
external `call_ext`/`load_ext` is blocked unless permitted by `trusted.txt` or the
world runs `trusted`; `ultrasafe` blocks both file and external access completely.

## 7. Header-level constants, macros, and calling modes

From `byondapi.h` (API banner `516.1674`, bundled in 516.1692):

| Item | Definition/behavior |
|---|---|
| `u1c/s1c`, `u2c/s2c`, `u4c/s4c`, `u8c/s8c` | integer aliases; on `DM_32BIT` `u4c=unsigned long`, `s4c=long`; on `DM_64BIT` `u4c=unsigned int`, `s4c=int`; `u8c/s8c` 64-bit |
| `NONE` | `u2cMAX` (`0xffff`), used for invalid string/resource IDs |
| `NOCH` | `u1cMAX` (`0xff`) |
| `BYOND_EXPORT` | `__declspec(dllexport)` on Windows; `__attribute__((visibility("default")))` on GCC/Unix |
| `DUNGPUB` | `__declspec(dllimport)` on Windows; empty on Unix (link with `libbyond.so`) |
| `THREAD_VAR` | `__declspec(thread)` / `__thread` for thread-local exception handler |
| `u1cMASK`…`u4cMASK`, `*MAX`, `s1cMAX=0x7f`, `s1cMIN=-0x7f`, `s2cMAX=0x7fff`, `s2cMIN=-0x7fff`, `s4cMAX=0x7fffffff`, `s4cMIN=-0x7fffffff` | range/mask macros |
| Architecture macros | Header detects `_X86`, `_X64`, `_ARM`, `DM_32BIT`/`DM_64BIT`; C++ wrapper uses `_SUPPORT_MOVES` for MSVC >=1800 / GCC >=5 |

Calling formats from `call_ext()`/`load_ext()` name prefixes:

- `byond:` — CDECL, signature `CByondValue fn(u4c n, CByondValue v[])`.
- `@` — STDCALL instead of CDECL (Windows 32-bit).
- `byond,await:` (introduced 516.1664) — function returns quickly and receives
  an extra final `CByondValue waiting_proc` (the `/callee` of the sleeping
  caller); later call `Byond_Return(&waiting_proc, &retval)` from any thread to
  resume the sleeping DM proc with `retval`. Example from header:
  `var/result = call("mylib", "byond,await:LongFunction")(arguments)`.

## 8. Exact function contracts and edge cases

From the 32 KB `byondapi.h` doc comments:

- **Error functions**:
  - `Byond_LastError(buf, &buflen)` thread-safe; returns true on success; if
    buffer too small, copies what fits with trailing NUL and sets required size;
    returns false when more room needed. Query required length with `buf=NULL`.
  - `Byond_SetLastError(err)` stores copy; `NULL` treated as empty string.
- **Version**: `Byond_GetVersion(&major, &build)`; `Byond_GetDMBVersion()`
  returns world `.dmb` version (516 here).
- **Value type/access**:
  - `ByondValue_Clear` → null; `ByondValue_Type` returns 1-byte intrinsic type.
  - `IsNull/IsNum/IsStr/IsList/IsTrue/IsType(src,typestr)`; `IsList` covers all
    list types; `IsType` acts like `istype(src,text2path(typestr))`.
  - `GetNum` returns `NaN` for non-numeric; `GetRef` returns 0 for non-ref.
  - `SetNum`; `SetStr` creates/interns NUL-terminated **UTF-8** string and
    increfs; blocks off main thread; on failure sets null. `SetStrId` does not
    validate/incref and maps `NONE`→0; `SetRef(type, ref)` does not validate
    or incref (use `Byond_TestRef`).
  - `Equals` (a == b) vs `Equiv` (`~=`; may block outside main thread unless
    trivially determined).
- **Threading**:
  - `Byond_ThreadSync(ByondCallback callback, void* data, bool block=false)`
    runs callback on the main thread (or immediately if already there). All
    references created inside the callback are **persistent**, even on the
    main thread. Blocking optional; returns callback result if blocked, null
    otherwise.
  - `Byond_GetStrId` returns existing ID or `NONE` without creating;
    `Byond_AddGetStrId` inserts if missing; both block off main thread.
  - Most runtime operations block off the main thread unless otherwise noted.
- **Variables/lists/pointers**:
  - `ReadVar/ReadVarByStrId` and `WriteVar/WriteVarByStrId` take object value,
    var name/string ID, result/value; block off main thread.
  - `CreateList` = `list()`, `CreateListLen(len)` = `new/list(len)`,
    `CreateDimensionalList(sizes, dimension)` = `new/list(sizes[0],...)`.
  - `ReadList`/`ReadListAssoc`: caller-provided array; if NULL or too small,
    returns false and writes required length (items; assoc uses key,value pairs
    sequentially, always multiple of 2); failure with `*len=0` means error.
  - `WriteList` replaces list contents in place; `ReadListIndex`/
    `WriteListIndex` accept numeric or associative key; `ListRemove` returns
    number removed, treats list items as items (unlike DM `-`), never fails.
  - `ReadPointer`/`WritePointer` read/write a BYOND pointer (`&` reference).
- **Proc calls/values**:
  - `CallProc`, `CallProcByStrId`, `CallGlobalProc`,
    `CallGlobalProcByStrId`: `waitfor=0`-style; if callee sleeps, call returns
    immediately and finishes later; `arg=NULL` with `arg_count=0` allowed;
    global variants require caller-initialized `result`.
  - `ToString(src, buf, &buflen)` formats like embedding in DM string `[...]`:
    objects with lowercase names prepend `"the"`, and `operator""` overload may
    be invoked; buffer-length query semantics like `LastError`; returns false
    with `*buflen=0` on failure.
  - `Byond_Return(waiting_proc, retval)` resumes an `await` call (true on
    success, false if waiting proc gone).
- **Geometry/creation**:
  - `Byond_Block(corner1, corner2, list, &len)` = `block(x1,y1,z1,x2,y2,z2)`
    with array-length query semantics.
  - `Byond_LocateIn(type, list_or_null, result)` = `locate(type)` or
    `locate(type) in list`; result referenced and can be null; returns true
    including "not found".
  - `Byond_LocateXYZ(xyz, result)` = `locate(x,y,z)`; result **not referenced**
    (turf or null); always returns true.
  - `Byond_New(type,args,arg_count,result)` = `new type(...)`;
    `Byond_NewArglist(type,arglist,result)` = `new type(arglist)` and requires
    result initialized first.
  - `Byond_Refcount(src,&result)` = `refcount(value)`; result initialized first.
  - `Byond_XYZ(src,&xyz)` / `Byond_PixLoc(src,&pixloc)` / `Byond_BoundPixLoc(src,
    dir,&pixloc)`: succeed for off-map atoms but return zero coordinates.
  - `Byond_CRASH(message)` triggers a BYOND runtime error like any VM crash; it
    performs **no stack unwinding** in the external library, so callers should
    avoid relying on destructors/catch blocks after calling it.

## 9. Reference counting and header-version inconsistency

`byondapi.h` contains comments from multiple API revisions:

- Top changelog:
  - 516.1651 reworked reference counting: main-thread calls produced temporary
    references with proper counts; other-thread calls and `Byond_ThreadSync`
    produced persistent references requiring `ByondValue_DecRef`.
  - **516.1674**: "Temporary refs have been abolished. All references are
    persistent. The ByondValue class attaches (accepts ownership without incref)
    a ref in its CByondValue constructor."
  - `Byond_LastError` changed from zero-arg returning `char*` to
    buffer/length; `ByondExtException` only thrown when thread-local handler
    flag set.
- However the older `REFERENCE COUNTING` comment block later in `byondapi.h`
  still describes temporary refs and mentions `ByondValue_DecTempRef()`, which
  is **not declared** in the installed header nor exported by `byondcore.dll`
  (the DLL exports only `ByondValue_IncRef`/`ByondValue_DecRef`). Treat the
  516.1674 top-of-file changelog and actual exports as authoritative.
- `ByondValue_IncRef`/`DecRef` apply to reference types (not null/num/string);
  decref of invalid refs is ignored; turfs are not reference-counted and should
  be stored as `CByondXYZ` across map resizes; DM `del()` scans Byondapi refs
  and invalidates values held by the library without clearing them.

## 10. Bundled C++ wrappers and sample build

`byondapi_cpp_wrappers.h/.cpp` provide RAII wrappers used by the sample:

- `ByondValue` wraps `CByondValue` 1:1:
  - `Attach()` accepts ownership without incref;
  - `Assign()` increfs;
  - `Detach()` clears wrapper without decref and returns raw `CByondValue`;
  - constructors from num/string/ref/list wrappers; move support when compiler
    supports it.
- `ByondValueResult` auto-detaches returned `ByondValue` so `call_ext` returns
  raw `CByondValue` owned by BYOND.
- `CatchingByondExceptions` / thread-local `byondExceptionHandler` controls
  whether failures throw `ByondExtException` (default C API returns bool/false
  and sets last error; throwing across module boundaries is avoided).
- Sample project `sample/Makefile` builds a 32-bit Linux shared object
  `byondapi_sample.so` with:
  ```make
  CC=gcc; CPP=g++
  CFLAGS=-m32 -pthread -g -Wall -Wno-deprecated -O3 -fno-strict-aliasing
  LDFLAGS=-m32 -shared $(BYOND_PATH)/libbyond.so
  ```
  linking against the BYOND installation's `libbyond.so`; Windows sample is an
  MSVC `.vcxproj` linking `byondapi.lib`.
- `sample/main.cpp` implements `AddNumbers(u4c n, ByondValue v[])` using the
  wrapper's `IsNum`/`GetNum` and returning `ByondValue(total).Detach()`;
  invocation `call_ext("byondapi_sample","byond:AddNumbers")(1,2,3)`. A strictly
  C version uses `ByondValue_IsNum`, `ByondValue_GetNum`, and `CByondValue`
  return; the header comment in the sample contains a stale typo
  `ByondValue_InitNum` (not a real API; use `ByondValue_SetNum`).
