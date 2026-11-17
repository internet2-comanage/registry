# UnixCluster plugin for COmanage Registry

The Unix Cluster plugin manages Unix Accounts for People. Each instance represents
a single (logical) Unix Cluster, configured via a Cluster of type
`UnixCluster.UnixClusters`.

This is a non-core plugin. To enable it:

```
bin/cake plugin --action activate --plugin UnixCluster
```

## Usernames

Unix Cluster Account usernames are copied from the Person Identifier of the cluster's Username Type and may be at most 32 characters. The plugin does not restrict which characters a username contains, so formats such as `user@domain` can be used where the target systems support them. For portable usernames, generate the Username Identifier with an Identifier Assignment whose Permitted Characters setting is *AlphaNumeric Only*. Characters such as `:`, `/`, `\`, whitespace, control characters or a leading `-` can break `/etc/passwd`, home directory paths, terminals and scripts on many systems.

See the [Unix Cluster Plugin documentation](https://spaces.at.internet2.edu/display/COmanage/Unix+Cluster+Plugin)
for more information.
