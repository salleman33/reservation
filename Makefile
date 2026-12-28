# Git ref (branch or tag) to package, e.g. make archives REF=v3.2.0
REF ?= master

.DEFAULT_GOAL := archives

# "locales" is also a directory
.PHONY: locales

# Update the .pot and .po files from the PHP and Twig sources, then compile the .mo files
locales:
	bash -e tools/extract_template.sh
	for po in locales/*.po; do msgfmt "$$po" -o "$${po%.po}.mo" || exit 1; done

archives: archivezip archivetar 

archivetar:
	git archive $(REF)  --prefix=reservation/  --output=reservation.tar

archivezip:
	git archive $(REF)  --format zip --prefix=reservation/  --output=reservation.zip

 
