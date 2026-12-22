# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Measure somewhere else, such as in a container | Implement `Contract\Worker`, and pass it to `BenchmarkRunner` |
| Present the results another way | Implement `Contract\Report`, or read the outcomes `BenchmarkRunner::run()` yields |
| Count the SQL queries of a benchmark | Implement `Contract\CountsQueries` in it |
| Add the command to another console application | Register `Command\RunCommand` in it |
