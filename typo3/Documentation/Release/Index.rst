..  _release:

=======
Release
=======

This chapter is for maintainers. It prepares artifacts; it does not authorize a
publication.

Release channels
================

The current product channel is **preview**:

* **Experimental** features are explicit opt-ins. They keep the normal security
  and validation boundaries, but their ergonomics and extension points can
  change with upgrade notes.
* **Preview** contracts prefer additive changes. A removal requires a diagnostic
  or changelog notice, replacement and recovery guidance, and at least one
  coordinated preview release unless an immediate security denial is required.
* **Stable** is reserved for a future release that explicitly declares a support
  window. No current feature or package has been promoted to stable or LTS.

Every deprecation records its first affected release, replacement, earliest
removal release, and rollback path. The legacy ``dphillips-export`` and
``typo3-fractal-export`` commands remain for at least one coordinated preview
release while ``typo3-fractal export`` is preferred.

Source distribution
===================

This repository provides product sources and a static component demonstration.
For installation use the Composer path repositories described in the installation
guide. The demo build does not produce registry packages.
