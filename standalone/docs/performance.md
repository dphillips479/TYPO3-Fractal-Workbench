# Large-library performance profiling

`PerformanceProfiler` records discovery, parsing, rendering, asset-resolution,
and export durations at workspace, library, or component scope. Reports expose
the same records as JSON and a slowest-first human view. Durations use the
process monotonic clock; CI should compare a retained baseline with a relative
regression ratio, never a brittle machine-specific millisecond ceiling.

`PerformanceCacheKey` requires all six invalidation categories in canonical
order: templates, metadata, scenarios, configuration, adapter versions, and
assets. Files/directories are content hashed, symlinks are rejected, and the
incremental JSON cache uses atomic promotion. Cache hits return the exact
serialized uncached value; the cache directory is disposable derived data.
