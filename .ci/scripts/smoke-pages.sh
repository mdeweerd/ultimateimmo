# Copyright (C) 2026 MDW <mdeweerd@users.noreply.github.com>
#
# This program is free software; you can redistribute it and/or modify
# it under the terms of the GNU General Public License as published by
# the Free Software Foundation; either version 3 of the License, or
# (at your option) any later version.
#
# This program is distributed in the hope that it will be useful,
# but WITHOUT ANY WARRANTY; without even the implied warranty of
# MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
# GNU General Public License for more details.
#
# You should have received a copy of the GNU General Public License
# along with this program. If not, see <https://www.gnu.org/licenses/>.
# Serves the CI instance and opens every page of the module, requiring
# each one to answer 200, hold no PHP error, and carry the marker of an
# allowed view: a page that answers 200 with the error inside (or a
# forbidden zone, which Dolibarr also answers with 200) is a failure,
# not a pass. Provenance: adapted from
# mdeweerd/dolibarr_module_bankimport (.ci/scripts/smoke-pages.sh);
# the page list lives in .ci/smoke-pages.txt so a page added to the
# module is a one-line change there.
set -uo pipefail

htdocs="${DOLIBARR_HTDOCS:?DOLIBARR_HTDOCS must point at the htdocs directory}"
port="${SMOKE_PORT:-8080}"
log="${SMOKE_LOG:-php-server.log}"
inventory="$(cd "$(dirname "$0")/.." && pwd)/smoke-pages.txt"

# Through a router on purpose: the built-in server serves from the
# directory it was started in, while the module pages include
# main.inc.php through paths relative to their own directory. The
# router runs each requested page from the directory of that page,
# the way Apache serves.
router="$(cd "$(dirname "$0")" && pwd)/smoke-router.php"
dolibarr_log="${DOLIBARR_DOCUMENTS_ROOT:-}/dolibarr.log"
# Only this step's requests are judged below: the functional test
# ran against the same instance before, and its log entries are
# not this step's failures. The Dolibarr file log (enabled by the
# activation at DEBUG level) starts empty here.
if [ -f "${dolibarr_log}" ]; then
	rm -f "${dolibarr_log}"
fi
php -S "127.0.0.1:${port}" -t "${htdocs}" "${router}" > "${log}" 2>&1 &
server=$!
trap 'kill "${server}" 2>/dev/null || true' EXIT
for _ in $(seq 1 30); do
	if curl -fsS -o /dev/null "http://127.0.0.1:${port}/index.php"; then
		break
	fi
	sleep 1
done

# What the served pages will gate on: a fresh CLI process reads the
# same instance the way the pages do. A page that answers 200 without
# its marker while this prints the module on points at the page path,
# not at the activation, so keep the precheck output next to the
# failures.
php "$(dirname "$0")/smoke-precheck.php" || true

# Core pages first, then every page of the module listed in
# .ci/smoke-pages.txt; the module pages are read as user 1, who holds
# the module rights after .ci/scripts/activate-module.php granted them
# the way the Permissions tab of the user card does.
pages=(
	"/index.php"
	"/admin/modules.php"
)
while IFS= read -r page; do
	case "${page}" in ''|\#*) continue ;; esac
	pages+=("${page}")
done < "${inventory}"

tmp=$(mktemp -d)
failed=0
for page in "${pages[@]}"; do
	body="${tmp}/page-$(echo "${page}" | tr '/?=&' '____').html"
	# The marker every answer of the page must carry: the pages of
	# the module print the Dolibarr main area (id-right), the css,
	# js, ajax and public endpoints emit their own payload, and a
	# specimen preview answers with the redirect to the PDF it
	# just built, so its followed target must carry the PDF magic.
	expect='id="id-right"'
	case "${page}" in
		/custom/ultimateimmo/css/*|/custom/ultimateimmo/js/*|/custom/ultimateimmo/ajax/*|/custom/ultimateimmo/public/*)
			expect=''
			;;
		*action=specimen*)
			expect='%PDF'
			;;
	esac
	code=$(curl -sS -o "${body}" -w '%{http_code}' "http://127.0.0.1:${port}${page}")
	# The built-in server writes the PHP errors to its own log, and
	# Dolibarr prints them in the page as well when it is not in
	# production mode: both are read.
	if [ "${code}" != "200" ]; then
		# A 404 or a 500 has no Location header: the empty grep would end
		# the step before the error line under pipefail, so it may find
		# nothing.
		location=$(curl -sS -o /dev/null -D - "http://127.0.0.1:${port}${page}" | { grep -i '^location:' || true; } | tr -d '\r')
		# A redirect answer is the contract of the old fiscal report
		# stubs: the smoke follows it and judges the target page with
		# the rules of a direct answer, so a broken target still
		# fails the run.
		if [ "${code}" = "301" ] || [ "${code}" = "302" ] || [ "${code}" = "303" ] || [ "${code}" = "307" ]; then
			code2=$(curl -sS -L -o "${body}" -w '%{http_code}' "http://127.0.0.1:${port}${page}")
			if [ "${code2}" = "200" ] && grep -qF -- "${expect}" "${body}"; then
				echo "  ${code}  ${page}  (${location})"
				continue
			fi
		fi
		echo "ERROR: ${page} answered ${code} ${location}"
		failed=1
	elif grep -qiE '(Fatal error|Parse error|Uncaught [A-Za-z]*(Error|Exception)|(Warning|Deprecated|Notice):.*on line)' "${body}"; then
		echo "ERROR: ${page} holds a PHP error or warning"
		grep -iE -m3 '(Fatal error|Parse error|Uncaught |Warning:|Deprecated:|Notice:)' "${body}" | cut -c1-300
		failed=1
	else
		# A page that answers 200 without its feature is the "200 with
		# the error inside" failure the CI must catch. The pages of
		# this module all print the Dolibarr main area, the id-right
		# marker of the expect computed above, which a forbidden
		# zone or an empty shell of main.inc.php does not; the
		# endpoints that emit CSS/JS/JSON instead of a page carry no
		# marker and only need the 200 and the no-PHP-error checks
		# above, and a specimen preview that renders its admin page
		# back instead of the PDF answers without its %PDF marker.
		if [ -n "${expect}" ] && ! grep -qF -- "${expect}" "${body}"; then
			# The page text says what the markers cannot: an empty shell
			# of main.inc.php, a forbidden zone or an unexpected answer all
			# look the same without it.
			text=$(perl -0777 -pe 's/<script\b[^>]*>.*?<\/script>//gs; s/<style\b[^>]*>.*?<\/style>//gs' "${body}" | sed 's/<[^>]*>/ /g' | tr -s ' \t\n\r' ' ' | cut -c1-340)
			echo "ERROR: ${page} answers 200 without its expected marker ('${expect}' missing): ${text}"
			failed=1
		else
			echo "  200  ${page}  ($(wc -c < "${body}") bytes)"
		fi
	fi
done

# The dictionary tabs are the one place where a pure page smoke
# reads a state a user never runs: the module data fills dicts 2
# to 6 only, and a user receives the diagnostic, compteur-type
# and indice tables empty (upstream ships no data for them) and
# fills them through the add form of dict.php. Exercise exactly
# that, from the empty state the module ships: add a row through
# the POST form (the session cookie and the token of the page,
# the actionadd submit the form carries), read the row back,
# open the edit form, update the row through actionmodify, toggle
# it with the activate and disable links, walk the delete
# confirmation and remove the row again. The smoke then judges
# the add, render, edit, toggle and delete paths a user runs on
# the dict tabs, and no row enters the database behind the back
# of the code under test. Tab 6 (cost types) stays out: its
# dictionary INSERT targets a table that does not exist, and
# the cost types have their own management pages (TODO.md,
# known limitations).
# The fiscal lot then inserted the owner fiscal class
# dictionary at tab 8, in front of the indice tab, which
# moved to 9: the tab ids are the position in the
# dictionaries arrays of the module descriptor, so a
# dictionary added in the middle shifts every tab behind
# it, and this walk and .ci/smoke-pages.txt follow the
# shift. The fiscal class activation seed runs on the FR
# demo only (the 24.0.4 job); on the IN demo of the 20.0.4
# job the tab starts empty, and the walk must pass from
# both states.
dict_marker='CISMDICT'
base="http://127.0.0.1:${port}"

dict_request() {
	# dict_request <file> <what> <url> [curl arguments...]
	local file="$1" what="$2" url="$3" code
	shift 3
	code=$(curl -sS -L -o "${file}" -w '%{http_code}' "$@" "${base}${url}")
	if [ "${code}" != "200" ]; then
		echo "ERROR: ${what} answered ${code}"
		failed=1
		return 1
	fi
	if grep -qiE '(Fatal error|Parse error|Uncaught [A-Za-z]*(Error|Exception)|(Warning|Deprecated|Notice):.*on line)' "${file}"; then
		echo "ERROR: ${what} holds a PHP error or warning"
		grep -iE -m3 '(Fatal error|Parse error|Uncaught |Warning:|Deprecated:|Notice:)' "${file}" | cut -c1-300
		failed=1
		return 1
	fi
	return 0
}

dict_workflow() {
	# dict_workflow <tabid> <add field>... -- <modify field>...
	local tabid="$1" addfields=() modifyfields=() jar file page what token rowid postargs field code
	shift
	addfields=()
	while [ $# -gt 0 ] && [ "$1" != "--" ]; do
		addfields+=("$1")
		shift
	done
	[ $# -gt 0 ] && shift
	modifyfields=("$@")

	jar="${tmp}/dict-${tabid}-cookies"
	file="${tmp}/dict-${tabid}.html"
	page="/custom/ultimateimmo/dict.php?id=${tabid}"
	what="dict.php?id=${tabid}"

	# The tab first: it opens the session (the cookie jar) and
	# prints the token the add form posts.
	if ! dict_request "${file}" "${what} on the read" "${page}" -b "${jar}" -c "${jar}"; then
		return
	fi
	token=$(grep -o 'name="token" value="[^"]*"' "${file}" | head -1 | sed -e 's/.*value="//' -e 's/"$//')
	if [ -z "${token}" ]; then
		echo "ERROR: ${what} carries no token to add a row with"
		failed=1
		return
	fi

	# Add, the way the form does (the submit button is actionadd).
	postargs=(-b "${jar}" -c "${jar}" --data-urlencode "token=${token}" --data-urlencode "actionadd=Add")
	for field in "${addfields[@]}"; do
		postargs+=(--data-urlencode "${field}")
	done
	if ! dict_request "${file}" "${what} on the add" "${page}" "${postargs[@]}"; then
		return
	fi

	# The row must be rendered now, and its rowid is the one its
	# own toggle link carries.
	if ! dict_request "${file}" "${what} after the add" "${page}" -b "${jar}" -c "${jar}"; then
		return
	fi
	if ! grep -qF -- "${dict_marker}" "${file}"; then
		echo "ERROR: ${what} does not render the added row"
		failed=1
		return
	fi
	rowid=$(perl -0777 -ne "print \$1 if /${dict_marker}(?:(?!<\/tr>).)*?rowid=(\d+)/s" "${file}")
	if [ -z "${rowid}" ]; then
		echo "ERROR: ${what} renders the added row without its rowid"
		failed=1
		return
	fi

	# The edit form, then the update through actionmodify.
	if ! dict_request "${file}" "${what} on the edit form" "${page}&rowid=${rowid}&action=edit&token=${token}" -b "${jar}" -c "${jar}"; then
		return
	fi
	postargs=(-b "${jar}" -c "${jar}" --data-urlencode "token=${token}" --data-urlencode "actionmodify=Modify" --data-urlencode "rowid=${rowid}")
	for field in "${modifyfields[@]}"; do
		postargs+=(--data-urlencode "${field}")
	done
	if ! dict_request "${file}" "${what} on the modify" "${page}" "${postargs[@]}"; then
		return
	fi

	# Toggle, the way the page does it: plain GET links.
	if ! dict_request "${file}" "${what} on disable" "${page}&rowid=${rowid}&action=disable&token=${token}" -b "${jar}" -c "${jar}"; then
		return
	fi
	if ! grep -qF -- "${dict_marker}" "${file}"; then
		echo "ERROR: ${what} does not render the row after disable"
		failed=1
		return
	fi
	if ! dict_request "${file}" "${what} on activate" "${page}&rowid=${rowid}&action=activate&token=${token}" -b "${jar}" -c "${jar}"; then
		return
	fi

	# Delete: the confirmation page of the link, then the
	# confirmed delete the dialog posts.
	if ! dict_request "${file}" "${what} on the delete confirmation" "${page}&rowid=${rowid}&action=delete&token=${token}" -b "${jar}" -c "${jar}"; then
		return
	fi
	if ! dict_request "${file}" "${what} on the delete" "${page}" -b "${jar}" -c "${jar}" \
		--data-urlencode "token=${token}" --data-urlencode "action=confirm_delete" \
		--data-urlencode "confirm=yes" --data-urlencode "rowid=${rowid}"; then
		return
	fi

	# The row must be gone.
	if ! dict_request "${file}" "${what} after the delete" "${page}" -b "${jar}" -c "${jar}"; then
		return
	fi
	if grep -qF -- "${dict_marker}" "${file}"; then
		echo "ERROR: ${what} still renders the deleted row"
		failed=1
		return
	fi
	echo "  ok   ${what} add, read, edit, toggle, delete (rowid ${rowid})"
}

dict_workflow 1 code="${dict_marker}" 'label=CI smoke dict row' -- code="${dict_marker}" 'label=CI smoke dict row 2'
dict_workflow 2 code="${dict_marker}" 'label=CI smoke dict row' -- code="${dict_marker}" 'label=CI smoke dict row 2'
dict_workflow 3 code="${dict_marker}" 'label=CI smoke dict row' -- code="${dict_marker}" 'label=CI smoke dict row 2'
dict_workflow 4 code="${dict_marker}" 'label=CI smoke dict row' -- code="${dict_marker}" 'label=CI smoke dict row 2'
dict_workflow 5 code="${dict_marker}" 'label=CI smoke dict row' -- code="${dict_marker}" 'label=CI smoke dict row 2'
dict_workflow 7 ref="${dict_marker}" 'label=CI smoke dict row' -- ref="${dict_marker}" 'label=CI smoke dict row 2'
dict_workflow 8 ref="${dict_marker}" 'label=CI smoke dict row' -- ref="${dict_marker}" 'label=CI smoke dict row 2'
dict_workflow 9 "type_indice=${dict_marker}" 'amount=1.25' date_start_addday=1 date_start_addmonth=1 date_start_addyear=2026 date_end_addday=31 date_end_addmonth=12 date_end_addyear=2026 \
	-- "type_indice=${dict_marker}" 'amount=1.5' date_start_editday=2 date_start_editmonth=2 date_start_edityear=2026 date_end_editday=30 date_end_editmonth=11 date_end_edityear=2026

# The left menu opens the two generation pages with plain GETs:
# "Generate receipts" and "Add all payments" used to carry
# action=createall, which the CSRF protection of a hardened user
# (MAIN_SECURITY_CSRF_WITH_TOKEN 3, the level the activation now
# sets) refuses on a GET, so both menu entries answered 403. The
# receipt entry now carries no action and the card defaults to
# its generation form, the payment entry carries
# actionlist=createall, a parameter the CSRF check never reads
# and the card renders its payment list on. Require both menu
# targets to answer the form the menu stands for.
if ! dict_request "${tmp}/menu-receipt.html" "the receipt card of the Generate-receipts menu" "/custom/ultimateimmo/receipt/immoreceipt_card.php" \
	|| ! grep -qF 'name="action" value="addall"' "${tmp}/menu-receipt.html"; then
	echo "ERROR: the receipt card answers no generation form on the menu GET"
	failed=1
fi
if ! dict_request "${tmp}/menu-payment.html" "the payment card of the Add-all-payments menu" "/custom/ultimateimmo/payment/immopayment_card.php?actionlist=createall" \
	|| ! grep -qF 'name="button_addallpayment"' "${tmp}/menu-payment.html"; then
	echo "ERROR: the payment card answers no generation form on the menu GET"
	failed=1
fi

# The preadcharges card is the target of the cost-repartition
# menu entry. The page drafts a year selection whose repartition
# screen has never been implemented (upstream carries the same
# stub), and the "List" submit used to land on an empty center:
# the card must answer its year form on the bare GET, and the
# submit without a year must come back to that form. A year the
# CI instance cannot offer (no adjust cost type is configured,
# the selector stays empty) stays out of the walk: the smoke
# reads the states a user of the shipped module runs.
preadjar="${tmp}/preadcharges-cookies"
if ! dict_request "${tmp}/preadcharges.html" "the preadcharges card on the bare GET" "/custom/ultimateimmo/cost/immopreadcharges_card.php" \
	-b "${preadjar}" -c "${preadjar}" \
	|| ! grep -qF 'name="action" value="add"' "${tmp}/preadcharges.html"; then
	echo "ERROR: the preadcharges card answers no year form on the bare GET"
	failed=1
fi
token=$(grep -o 'name="token" value="[^"]*"' "${tmp}/preadcharges.html" | head -1 | sed -e 's/.*value="//' -e 's/"$//')
if [ -z "${token}" ]; then
	echo "ERROR: the preadcharges year form carries no token to submit with"
	failed=1
fi
if [ -n "${token}" ]; then
	if ! dict_request "${tmp}/preadcharges.html" "the preadcharges card on the List submit without a year" "/custom/ultimateimmo/cost/immopreadcharges_card.php" \
		-b "${preadjar}" -c "${preadjar}" \
		--data-urlencode "token=${token}" --data-urlencode 'action=add'; then
		:
	fi
	if ! grep -qF 'name="action" value="add"' "${tmp}/preadcharges.html"; then
		echo "ERROR: the preadcharges List submit does not come back to the year form"
		failed=1
	fi
fi

# The compteur card completes the dict workflows with the one
# write path they do not cover: the card create. The ref of
# ImmoCompteur carries notnull without a default and visible 2,
# so the create form never printed it and every form create
# died on ErrorFieldRequired before ImmoCompteur::create()
# could overwrite the ref with the rowid; the ref defaults to
# '(PROV)' now, the way ImmoRent does. Walk what a user runs,
# from the state the module ships: add a type row through the
# dict tab 7 form, require it in the selector of the create
# form (the (active:=:1) filter of compteur_type_id must read
# it back), add the compteur through the form POST, read the
# statement on the card, edit it through the update POST,
# delete it through the confirmation, and remove the type row
# again.
compteur_marker='CISMCTYPE'
compteur_workflow() {
	local jar="${tmp}/compteur-cookies"
	local file="${tmp}/compteur.html"
	local dict_page='/custom/ultimateimmo/dict.php?id=7'
	local page='/custom/ultimateimmo/compteur/immocompteur_card.php'
	local token rowid compteurid

	if ! dict_request "${file}" 'dict.php?id=7 on the type read for the compteur' "${dict_page}" -b "${jar}" -c "${jar}"; then
		return
	fi
	token=$(grep -o 'name="token" value="[^"]*"' "${file}" | head -1 | sed -e 's/.*value="//' -e 's/"$//')
	if [ -z "${token}" ]; then
		echo "ERROR: dict.php?id=7 carries no token to add a compteur type with"
		failed=1
		return
	fi
	if ! dict_request "${file}" 'dict.php?id=7 on the type add for the compteur' "${dict_page}" -b "${jar}" -c "${jar}" \
		--data-urlencode "token=${token}" --data-urlencode 'actionadd=Add' \
		--data-urlencode "ref=${compteur_marker}" --data-urlencode 'label=CI smoke compteur type'; then
		return
	fi
	if ! dict_request "${file}" 'dict.php?id=7 after the type add for the compteur' "${dict_page}" -b "${jar}" -c "${jar}"; then
		return
	fi
	rowid=$(perl -0777 -ne "print \$1 if /${compteur_marker}(?:(?!<\/tr>).)*?rowid=(\d+)/s" "${file}")
	if [ -z "${rowid}" ]; then
		echo "ERROR: dict.php?id=7 renders the added compteur type without its rowid"
		failed=1
		return
	fi

	if ! dict_request "${file}" 'the compteur card on the create form' "${page}?action=create" -b "${jar}" -c "${jar}"; then
		return
	fi
	if ! grep -qF -- "value=\"${rowid}\"" "${file}"; then
		echo "ERROR: the compteur card create form does not offer the added type"
		failed=1
		return
	fi
	token=$(grep -o 'name="token" value="[^"]*"' "${file}" | head -1 | sed -e 's/.*value="//' -e 's/"$//')
	if [ -z "${token}" ]; then
		echo "ERROR: the compteur card create form carries no token to add with"
		failed=1
		return
	fi

	# The create form posts a backtopage holding the __ID__
	# placeholder: on success the core add include substitutes the
	# new id and redirects to the card view, whose Modify button
	# carries the id the next step reads. Without it the core falls
	# back to the list, which renders the statement with no id link.
	# The Dolibarr file log at DEBUG level answers what the page
	# hides: read its window around the add when the id is missing.
	logstart=0
	if [ -f "${dolibarr_log}" ]; then
		logstart=$(wc -l < "${dolibarr_log}")
	fi
	# The jquery calendar posts a text input named date_relever next to
	# its hidden day/month/year inputs, and core gates every field on
	# GETPOSTISSET(fieldname): the POST must carry the text input too, or
	# the add loop skips the date and the insert answers
	# ErrorFieldRequired ImmoCompteurDateStatement. The raw value itself
	# is ignored for date fields, core rebuilds it from the parts.
	if ! dict_request "${file}" 'the compteur card on the add' "${page}" -b "${jar}" -c "${jar}" \
		--data-urlencode "token=${token}" --data-urlencode 'action=add' \
		--data-urlencode "backtopage=${page}?id=__ID__" \
		--data-urlencode "compteur_type_id=${rowid}" \
		--data-urlencode 'date_relever=06/15/2026' \
		--data-urlencode 'date_releverday=15' --data-urlencode 'date_relevermonth=6' --data-urlencode 'date_releveryear=2026' \
		--data-urlencode 'qty=1.25'; then
		return
	fi
	if ! grep -qF -- '1.25' "${file}"; then
		echo "ERROR: the compteur card does not render the added statement"
		failed=1
		return
	fi
	compteurid=$(perl -0777 -ne "print \$1 if /id=(\d+)&(?:amp;)?action=edit&(?:amp;)?token=/" "${file}")
	if [ -z "${compteurid}" ]; then
		echo "ERROR: the compteur card renders the added statement without its id"
		# The page text says what the markers cannot: an add that
		# failed and re-rendered its form, or a view without its
		# button, look the same without it.
		# The Dolibarr event messages print at llxFooter, at the end
		# of the page, so the excerpt carries the head of the main
		# area and the tail of the whole page. The ERROR prefix is on
		# purpose: the annotation step of the workflow surfaces only
		# the ERROR: lines of the smoke log.
		text=$(perl -0777 -pe 's/<script\b[^>]*>.*?<\/script>//gs; s/<style\b[^>]*>.*?<\/style>//gs; s/^.*?id="id-right"//s' "${file}" | sed 's/<[^>]*>/ /g' | tr -s ' \t\n\r' ' ' | cut -c1-1200)
		endtext=$(perl -0777 -pe 's/<script\b[^>]*>.*?<\/script>//gs; s/<style\b[^>]*>.*?<\/style>//gs' "${file}" | sed 's/<[^>]*>/ /g' | tr -s ' \t\n\r' ' ' | awk '{print substr($0, length($0)-599)}')
		# The event messages render as error/warning divs, or as a
		# jnotify call when the page runs its messages through ajax:
		# read both, the text tail only holds the footer box.
		msgs=$(grep -oE 'class="(error|warning)"[^>]*>[^<]{0,200}' "${file}" | head -4 | tr '\n' ' ' | cut -c1-200)
		jmsgs=$(grep -oE 'jnotify\("[^"]{0,300}' "${file}" | head -4 | tr '\n' ' ' | cut -c1-400)
		echo "ERROR: page text head: ${text}"
		echo "ERROR: page messages: ${msgs}"
		echo "ERROR: page jnotify messages: ${jmsgs}"
		echo "ERROR: page text end: ${endtext}"
		# The Dolibarr file log carries the SQL of the add and its
		# error at DEBUG level: the page only hides them.
		if [ -f "${dolibarr_log}" ]; then
			echo "ERROR: dolibarr.log window of the add:"
			tail -n +"$((logstart + 1))" "${dolibarr_log}" | grep -aiE 'immocompteur|ErrorFieldRequired|DB_ERROR|Mandatory|query fail' | tail -40 | cut -c1-260 | sed 's/^/ERROR: dolibarr.log window: /'
		fi
		failed=1
		return
	fi

	if ! dict_request "${file}" 'the compteur card on the edit form' "${page}?id=${compteurid}&action=edit" -b "${jar}" -c "${jar}"; then
		return
	fi
	token=$(grep -o 'name="token" value="[^"]*"' "${file}" | head -1 | sed -e 's/.*value="//' -e 's/"$//')
	if [ -z "${token}" ]; then
		echo "ERROR: the compteur card edit form carries no token to update with"
		failed=1
		return
	fi
	if ! dict_request "${file}" 'the compteur card on the update' "${page}" -b "${jar}" -c "${jar}" \
		--data-urlencode "token=${token}" --data-urlencode 'action=update' --data-urlencode "id=${compteurid}" \
		--data-urlencode "compteur_type_id=${rowid}" \
		--data-urlencode 'date_relever=06/15/2026' \
		--data-urlencode 'date_releverday=15' --data-urlencode 'date_relevermonth=6' --data-urlencode 'date_releveryear=2026' \
		--data-urlencode 'qty=2.5'; then
		return
	fi
	if ! grep -qF -- '2.50' "${file}"; then
		echo "ERROR: the compteur card does not render the updated statement"
		failed=1
		return
	fi

	if ! dict_request "${file}" 'the compteur card on the delete confirmation' "${page}?id=${compteurid}&action=delete&token=${token}" -b "${jar}" -c "${jar}"; then
		return
	fi
	if ! dict_request "${file}" 'the compteur card on the delete' "${page}" -b "${jar}" -c "${jar}" \
		--data-urlencode "token=${token}" --data-urlencode 'action=confirm_delete' \
		--data-urlencode 'confirm=yes' --data-urlencode "id=${compteurid}"; then
		return
	fi
	if grep -qF -- '2.50' "${file}"; then
		echo "ERROR: the compteur list still renders the deleted statement"
		failed=1
		return
	fi

	if ! dict_request "${file}" 'dict.php?id=7 on the type delete for the compteur' "${dict_page}" -b "${jar}" -c "${jar}" \
		--data-urlencode "token=${token}" --data-urlencode 'action=confirm_delete' \
		--data-urlencode 'confirm=yes' --data-urlencode "rowid=${rowid}"; then
		return
	fi
	if ! dict_request "${file}" 'dict.php?id=7 after the type delete for the compteur' "${dict_page}" -b "${jar}" -c "${jar}"; then
		return
	fi
	if grep -qF -- "${compteur_marker}" "${file}"; then
		echo "ERROR: dict.php?id=7 still renders the deleted compteur type"
		failed=1
		return
	fi
	echo "  ok   the compteur card add, read, edit, delete (compteur id ${compteurid})"
}
compteur_workflow

# The button crawl of the module pages: the CSRF protection of the
# core (MAIN_SECURITY_CSRF_WITH_TOKEN at its default 3 on both
# versions of the matrix) refuses every GET action outside a short
# exempt list (create, edit, presend, preview and friends), so an
# action button without its token answers the refusal page instead
# of its feature: the Lot fiscal button of the property card and
# the export buttons of the declarations page answered the refusal
# this way. The crawl is generic on purpose: it seeds one owner
# and one validated property through the class API, opens the
# entry pages in one session (the property card, the 2042SPE and
# the IFI tabs of the declarations page of the seeded owner),
# then follows EVERY button the module pages render (the anchors
# of the butAction family), page after page up to two levels,
# judging each answer: the HTML pages carry the Dolibarr main
# area, no refusal and no PHP error, and the streamed downloads
# (the PDF and spreadsheet exports) answer non-empty. A button
# without its token fails the crawl with its refusal, so the run
# stays green only while every button the module renders works,
# the buttons of a new page enter the crawl the day the page
# joins the entries.
crawlseed=$(php "$(dirname "$0")/seed-button-data.php" 2>&1) || {
	echo "${crawlseed}"
	echo "ERROR: the button crawl cannot seed its owner and property"
	failed=1
	crawlseed=""
}
crawldir="${tmp}/crawl"
mkdir -p "${crawldir}"
: > "${crawldir}/seen.txt"
crawljar="${crawldir}/jar.txt"
crawlyear=$(date +%Y)
crawlqueue=()
if [ -n "${crawlseed}" ]; then
	crawlowner=${crawlseed##*OWNERID=}
	crawlowner=${crawlowner%%[!0-9]*}
	crawlproperty=${crawlseed##*PROPERTYID=}
	crawlproperty=${crawlproperty%%[!0-9]*}
	crawlrenter=${crawlseed##*RENTERID=}
	crawlrenter=${crawlrenter%%[!0-9]*}
	crawlrent=${crawlseed##*RENTID=}
	crawlrent=${crawlrent%%[!0-9]*}
	crawlreceipt=${crawlseed##*RECEIPTID=}
	crawlreceipt=${crawlreceipt%%[!0-9]*}
	crawlstandalone=${crawlseed##*STANDALONEID=}
	crawlstandalone=${crawlstandalone%%[!0-9]*}
	crawlpayment=${crawlseed##*PAYMENTID=}
	crawlpayment=${crawlpayment%%[!0-9]*}
	crawlcompteur=${crawlseed##*COMPTEURID=}
	crawlcompteur=${crawlcompteur%%[!0-9]*}
	crawlloan=${crawlseed##*LOANID=}
	crawlloan=${crawlloan%%[!0-9]*}
	crawlqueue=(
		"0|${base}/custom/ultimateimmo/property/immoproperty_card.php?id=${crawlproperty}"
		"0|${base}/custom/ultimateimmo/fiscal/immodeclarations.php?form=2042SPE&year=${crawlyear}&fk_owner=${crawlowner}"
		"0|${base}/custom/ultimateimmo/fiscal/immodeclarations.php?form=IFI&year=${crawlyear}&fk_owner=${crawlowner}"
	)
fi
crawlcount=0
crawlopened=0
while [ "${#crawlqueue[@]}" -gt 0 ] && [ "${crawlcount}" -lt 60 ]; do
	crawlentry="${crawlqueue[0]}"
	crawlqueue=("${crawlqueue[@]:1}")
	crawldepth="${crawlentry%%|*}"
	crawlurl="${crawlentry#*|}"
	# Every page opens once, whatever token its link carried: the
	# key strips the token and the anchor of the address.
	crawlkey=$(printf '%s' "${crawlurl}" | sed -e 's/[?&]token=[0-9a-f]*$//' -e 's/[?&]token=[0-9a-f]*&/\&/g' -e 's/#.*//')
	if grep -qxF -- "${crawlkey}" "${crawldir}/seen.txt"; then
		continue
	fi
	echo "${crawlkey}" >> "${crawldir}/seen.txt"
	crawlcount=$((crawlcount + 1))
	crawlfile="${crawldir}/page-$(echo "${crawlkey}" | tr '/?=&' '____').html"
	crawlanswer=$(curl -sS -L -o "${crawlfile}" -w '%{http_code} %{content_type}' -b "${crawljar}" -c "${crawljar}" "${crawlurl}")
	crawlcode="${crawlanswer%% *}"
	crawltype="${crawlanswer#* }"
	if [ "${crawlcode}" != "200" ]; then
		echo "ERROR: the button page ${crawlkey} answered ${crawlcode}"
		failed=1
		continue
	fi
	case "${crawltype}" in
		text/html*)
		if grep -qiE 'refused by CSRF protection' "${crawlfile}"; then
			echo "ERROR: the button page ${crawlkey} answers the CSRF refusal (a link to it carries no token)"
			failed=1
		elif grep -qiE '(Fatal error|Parse error|Uncaught [A-Za-z]*(Error|Exception)|(Warning|Deprecated|Notice):.*on line)' "${crawlfile}"; then
			echo "ERROR: the button page ${crawlkey} holds a PHP error or warning"
			failed=1
		elif ! grep -qF -- 'id="id-right"' "${crawlfile}"; then
			echo "ERROR: the button page ${crawlkey} answers without the Dolibarr main area"
			failed=1
		else
			echo "  200  ${crawlkey}  ($(wc -c < "${crawlfile}") bytes)"
			crawlopened=$((crawlopened + 1))
			# The buttons the page renders continue the crawl, the
			# anchors of the butAction family only: the walk clicks
			# the buttons of the module, not its tabs or its lists.
			if [ "${crawldepth}" -lt 2 ]; then
				perl -0777 -ne 'while (/<a\b([^>]*)>/g) { $t=$1; if ($t =~ /class="[^"]*butAction/ && $t =~ /href="([^"]*)"/) { my $h=$1; print "$h\n" unless $h =~ /^#/; } }' "${crawlfile}" > "${crawldir}/hrefs.txt"
				while IFS= read -r crawlhref; do
					[ -n "${crawlhref}" ] || continue
					crawlhref=${crawlhref//&amp;/\&}
					case "${crawlhref}" in
						/custom/ultimateimmo/*) ;;
						*) continue ;;
					esac
					crawlqueue+=("$((crawldepth + 1))|${base}${crawlhref}")
				done < "${crawldir}/hrefs.txt"
			fi
		fi
		;;
		*)
		if [ "$(wc -c < "${crawlfile}")" -lt 100 ]; then
			echo "ERROR: the button page ${crawlkey} streams only $(wc -c < "${crawlfile}") byte(s) of ${crawltype}"
			failed=1
		else
			echo "  200  ${crawlkey}  (download ${crawltype%,} $(wc -c < "${crawlfile}") bytes)"
			crawlopened=$((crawlopened + 1))
		fi
		;;
	esac
done
# The two reported regressions stay under a structural check as
# well: the property card renders the Lot fiscal button with its
# token and the declarations page renders the exports with theirs.
if [ -n "${crawlseed}" ]; then
	if ! grep -rqF -- 'action=makebuilding&amp;token=' "${crawldir}"; then
		echo "ERROR: the crawl found no Lot fiscal button with its CSRF token"
		failed=1
	fi
	if ! grep -rqF -- 'action=pdf&amp;token=' "${crawldir}"; then
		echo "ERROR: the crawl found no PDF export button with its CSRF token"
		failed=1
	fi
	# The declarations page keeps its owner preselected from its
	# fk_owner parameter.
	if ! grep -rqF -- "<option value=\"${crawlowner}\" selected>" "${crawldir}"; then
		echo "ERROR: the crawl found no declarations page with its owner preselected from the fk_owner parameter"
		failed=1
	fi
	# No preview link of the module may start its file parameter
	# with an encoded slash: the core builds that parameter from
	# the subdirectory a card passes to its documents area, and a
	# leading slash in the subdirectory shows in the anchor (the
	# maintenance chat of the 2026-12-06).
	if grep -rqF -- 'attachment=0&amp;file=%2F' "${crawldir}"; then
		echo "ERROR: the crawl found a preview link whose file parameter starts with an encoded slash"
		failed=1
	fi

	if [ "${crawlopened}" -lt 8 ]; then
		echo "ERROR: the button crawl opened only ${crawlopened} page(s) of the module, the walk expects the cards and the exports of the seeded record"
		failed=1
	fi
fi

# The seeded card walk of the rental chain: the plain walk of
# .ci/smoke-pages.txt opens every page without its record id, so
# the paths a fetched record runs never executed: the note pages
# short-circuit their upload dir without an id and the renter
# card never read its thirdparty, so the two warnings the review
# reported stayed invisible to the smoke. The seed prints the ids
# of the chain it builds and the walk opens each record the way a
# user reaches it after the demo or a real entry: the cards of
# the owner, the renter (whose record carries no thirdparty), the
# lease, the receipt and the payment, the note page of the meter
# and the value evolution graph of the property (whose seed
# valuation lets the page run its chart path, the plain walk
# opening the same page without any id never reaching the engine
# behind it), each judged on its body the way the crawl judges
# its pages. The building the Lot button of the crawl created joins
# the walk: its note page carries the same guard.
if [ -n "${crawlseed}" ]; then
	seededcard() {
		# seededcard <label> <path>
		dict_request "${tmp}/seeded-$(echo "$2" | tr '/?=&' '____').html" "the seeded ${1}" "$2" -b "${crawljar}" -c "${crawljar}"
	}
	seededcard 'owner card' "/custom/ultimateimmo/owner/immoowner_card.php?id=${crawlowner}"
	seededcard 'renter card without thirdparty' "/custom/ultimateimmo/renter/immorenter_card.php?id=${crawlrenter}"
	seededcard 'renter documents' "/custom/ultimateimmo/renter/immorenter_document.php?id=${crawlrenter}"
	# The seeded renter carries no thirdparty: the agenda family
	# (case 7 of TODO.md) gets its first covered page.
	seededcard 'renter agenda' "/custom/ultimateimmo/renter/immorenter_agenda.php?id=${crawlrenter}"
	# The note of the seeded renter reads its upload dir and its
	# banner the way its agenda does.
	seededcard 'renter note' "/custom/ultimateimmo/renter/immorenter_note.php?id=${crawlrenter}"
	seededcard 'lease card' "/custom/ultimateimmo/rent/immorent_card.php?id=${crawlrent}"
	# The documents, the note and the agenda of the seeded lease read
	# their upload dir on the entity of the record (the fetch of
	# ImmoRent never fills its entity) and their timeline the info of
	# the record (TODO.md case 93).
	seededcard 'lease documents' "/custom/ultimateimmo/rent/immorent_document.php?id=${crawlrent}"
	seededcard 'lease note' "/custom/ultimateimmo/rent/immorent_note.php?id=${crawlrent}"
	seededcard 'lease agenda' "/custom/ultimateimmo/rent/immorent_agenda.php?id=${crawlrent}"
	seededcard 'receipt card' "/custom/ultimateimmo/receipt/immoreceipt_card.php?id=${crawlreceipt}"
	# The standalone receipt of the seed carries no renter and no
	# rent: its card reads the fetch of a receipt without its links.
	seededcard 'receipt card without renter or rent' "/custom/ultimateimmo/receipt/immoreceipt_card.php?id=${crawlstandalone}"
	# The documents, the note and the agenda of the seeded receipt
	# read their banner without its thirdparty (no fk_soc).
	seededcard 'receipt documents' "/custom/ultimateimmo/receipt/immoreceipt_document.php?id=${crawlreceipt}"
	seededcard 'receipt note' "/custom/ultimateimmo/receipt/immoreceipt_note.php?id=${crawlreceipt}"
	seededcard 'receipt agenda' "/custom/ultimateimmo/receipt/immoreceipt_agenda.php?id=${crawlreceipt}"
	seededcard 'payment card' "/custom/ultimateimmo/payment/immopayment_card.php?id=${crawlpayment}"
	seededcard 'value evolution graph of the property' "/custom/ultimateimmo/valuation/immovaluation_graph.php?id=${crawlproperty}"
	# The DolGraph of the core builds the html of its charts
	# without printing them: the pages print what their draw
	# built, so the rendered html must carry the placeholder div
	# of every chart family (the reported charts page answered
	# its filters without any chart).
	graphfile=$(find "${tmp}" -maxdepth 1 -name 'seeded-_custom_ultimateimmo_valuation_immovaluation_graph.php_id_*.html' -print -quit 2>/dev/null || true)
	if [ -n "${graphfile}" ]; then
		if ! grep -q -- 'placeholder_' "${graphfile}"; then
			echo "ERROR: the value evolution graph page holds no chart div, the draw of the DolGraph must print its show"
			failed=1
		fi
	fi
	seededcard 'valuation charts of the property' "/custom/ultimateimmo/valuation/immovaluation_charts.php?scope=property&id=${crawlproperty}"
	chartsfile=$(find "${tmp}" -maxdepth 1 -name 'seeded-_custom_ultimateimmo_valuation_immovaluation_charts.php_scope_property_id_*.html' -print -quit 2>/dev/null || true)
	if [ -n "${chartsfile}" ]; then
		chartscount=$(grep -o -- 'placeholder_' "${chartsfile}" | wc -l)
		if [ "${chartscount}" -lt 3 ]; then
			echo "ERROR: the valuation charts page holds ${chartscount} chart div, the absolute, base 100 and sum charts must print their DolGraph"
			failed=1
		fi
		# The three charts share one row on the page (the maintenance chat
		# of the 2026-12-06): the row wrapper answers the layout.
		if ! grep -qF -- 'valuationcharts-row' "${chartsfile}"; then
			echo "ERROR: the valuation charts page prints no single row for its three charts"
			failed=1
		fi
	fi
	seededcard 'valuation charts of the portfolio' "/custom/ultimateimmo/valuation/immovaluation_charts.php?scope=portfolio"
	chartsfile=$(find "${tmp}" -maxdepth 1 -name 'seeded-_custom_ultimateimmo_valuation_immovaluation_charts.php_scope_portfolio.html' -print -quit 2>/dev/null || true)
	if [ -n "${chartsfile}" ]; then
		chartscount=$(grep -o -- 'placeholder_' "${chartsfile}" | wc -l)
		if [ "${chartscount}" -lt 3 ]; then
			echo "ERROR: the portfolio valuation charts page holds ${chartscount} chart div, the absolute, base 100 and sum charts must print their DolGraph"
			failed=1
		fi
	fi
	seededcard 'valuation charts of the owner' "/custom/ultimateimmo/valuation/immovaluation_charts.php?scope=owner&fk_owner=${crawlowner}"
	chartsfile=$(find "${tmp}" -maxdepth 1 -name 'seeded-_custom_ultimateimmo_valuation_immovaluation_charts.php_scope_owner_fk_owner_*.html' -print -quit 2>/dev/null || true)
	if [ -n "${chartsfile}" ]; then
		chartscount=$(grep -o -- 'placeholder_' "${chartsfile}" | wc -l)
		if [ "${chartscount}" -lt 3 ]; then
			echo "ERROR: the owner valuation charts page holds ${chartscount} chart div, the absolute, base 100 and sum charts must print their DolGraph"
			failed=1
		fi
	fi

	# The data export and import page reads under its left menu entry
	# (the maintenance chat of the 2026-12-06): the menu rows only
	# write at the first activation, an instance activated with an
	# older descriptor never saw the entry, and the rebuild of the
	# menus at every upgrade repairs it. The crawl opens the module
	# pages of the properties menu, whose left menu lists the entry,
	# and the walk of the page list keeps opening the data page.
	if ! grep -rqF -- 'admin/immodata.php' "${crawldir}"; then
		echo "ERROR: the crawl found no left menu entry of the data page, the fiscalite family lists it"
		failed=1
	fi
	# The schedule page of the seeded loan answers the payment flow
	# the way a user runs it (the maintenance chat of the
	# 2026-12-05): the walk opens the schedule, takes the Pay link
	# of the first period with its token, requires the prefilled
	# addpayment form, posts a corrected payment and requires the
	# payment row listed and the paid period reading its status.
	schedulefile="${tmp}/seeded-_custom_ultimateimmo_loan_immoloan_schedule.php_id_${crawlloan}.html"
	seededcard 'loan schedule' "/custom/ultimateimmo/loan/immoloan_schedule.php?id=${crawlloan}"
	if [ -n "${crawlloan}" ] && [ -f "${schedulefile}" ]; then
		paylinehref=$(grep -oE 'lineid=[0-9]+&amp;action=payline&amp;token=[0-9a-f]+' "${schedulefile}" 2>/dev/null | head -1 || true)
		if [ -z "${paylinehref}" ]; then
			echo "ERROR: the loan schedule carries no payline link with its token, the payment form cannot open"
			failed=1
		else
			firstlineid=${paylinehref%%&amp;*}
			firstlineid=${firstlineid#lineid=}
			# The replacement escapes its ampersand the way the
			# builddoc link above decodes its entities.
			paylineurl="/custom/ultimateimmo/loan/immoloan_schedule.php?id=${crawlloan}&${paylinehref//&amp;/\&}"
			payformfile="${tmp}/loan-payment-form.html"
			if dict_request "${payformfile}" "the payment form of the first period" "${paylineurl}" -b "${crawljar}" -c "${crawljar}"; then
				if ! grep -qF 'value="addpayment"' "${payformfile}"; then
					echo "ERROR: the payline form posts no addpayment action"
					failed=1
				fi
				paytoken=$(grep -oE 'name="token" value="[0-9a-f]+"' "${payformfile}" | head -1 | grep -oE '[0-9a-f]{8,}')
				if [ -n "${paytoken}" ]; then
					if dict_request "${tmp}/loan-payment-post.html" "the payment record of the first period" "/custom/ultimateimmo/loan/immoloan_schedule.php?id=${crawlloan}" \
						-b "${crawljar}" -c "${crawljar}" \
						-d "token=${paytoken}" -d "action=addpayment" -d "lineid=${firstlineid}" \
						-d "date_paymentday=1" -d "date_paymentmonth=1" -d "date_paymentyear=2026" \
						-d "label=UITESTBUTTON-PAYMENT" -d "amount=4400.00" -d "principal=4090.00" \
						-d "interest=300.00" -d "insurance=10.00" -d "payment_type=1"; then
						if ! grep -qF -- "UITESTBUTTON-PAYMENT" "${tmp}/loan-payment-post.html"; then
							echo "ERROR: the payments table lists no UITESTBUTTON-PAYMENT row, the payment was not recorded"
							failed=1
						fi
						if grep -qF -- "lineid=${firstlineid}&amp;action=payline" "${tmp}/loan-payment-post.html"; then
							echo "ERROR: the paid period still carries its Pay button"
							failed=1
						fi
					fi
				else
					echo "ERROR: the payment form carries no token, the record cannot post"
					failed=1
				fi
			fi
		fi
	fi
	seededcard 'meter note' "/custom/ultimateimmo/compteur/immocompteur_note.php?id=${crawlcompteur}"
	crawlbuilding=$(grep -rhoE 'immobuilding_card\.php\?id=[0-9]+' "${crawldir}" 2>/dev/null | head -1 | grep -oE '[0-9]+$' || true)
	if [ -n "${crawlbuilding}" ]; then
		seededcard 'building note of the Lot button' "/custom/ultimateimmo/building/immobuilding_note.php?id=${crawlbuilding}"
	fi

	# The receipt list opens the way a user reaches it and must hold
	# the rows the seed just created: the chained receipt carries no
	# thirdparty and the standalone one carries no renter either, and
	# the list used to inner-join both tables, hiding every receipt
	# of the demo behind an empty page.
	receiptlistfile="${tmp}/seeded-_custom_ultimateimmo_receipt_immoreceipt_list.php.html"
	seededcard 'receipt list' "/custom/ultimateimmo/receipt/immoreceipt_list.php"
	if [ -f "${receiptlistfile}" ]; then
		for ref in UITESTBUTTON-RECEIPT UITESTBUTTON-STANDALONE; do
			if ! grep -qF -- "${ref}" "${receiptlistfile}"; then
				echo "ERROR: the receipt list holds no ${ref} row, a receipt without a thirdparty or a renter must stay listed"
				failed=1
			fi
		done
	fi

	# The target filter of the property list keeps its ImmoTarget keys:
	# a value already translated once (Location) travels a second time
	# through the translator and the French agenda dictionary of the
	# core turns it into Lieu (the maintenance chat of the 2026-12-06).
	# The filter row prints its selects for the checked columns only,
	# so the walk first checks the target column the way the column
	# selector does (its saved selection), then reopens the list and
	# reads the label of the rent option: the module translation of
	# the instance, never the Lieu of the double translation; a
	# PHPUnit guards the keys of the field themselves.
	seededcard 'property list' "/custom/ultimateimmo/property/immoproperty_list.php"
	propertylistfile="${tmp}/seeded-_custom_ultimateimmo_property_immoproperty_list.php.html"
	if [ -f "${propertylistfile}" ]; then
		propertytoken=$(grep -o 'name="token" value="[^"]*"' "${propertylistfile}" | head -1 | sed -e 's/.*value="//' -e 's/"$//')
		if [ -z "${propertytoken}" ]; then
			echo "ERROR: the property list carries no token for its column selection"
			failed=1
		else
			dict_request "${tmp}/property-columns.html" "the column selection of the property list" "/custom/ultimateimmo/property/immoproperty_list.php" -b "${crawljar}" -c "${crawljar}" \
				--data-urlencode "token=${propertytoken}" \
				--data-urlencode "formfilteraction=listafterchangingselectedfields" \
				--data-urlencode "selectedfields=t.ref,t.label,t.fk_owner,t.address,t.zip,t.town,t.status,t.target"
			if [ ! -f "${tmp}/property-columns.html" ] || grep -qi 'refused by CSRF protection' "${tmp}/property-columns.html"; then
				echo "ERROR: the column selection of the property list refused the target column"
				failed=1
			else
				dict_request "${tmp}/property-list-target.html" "the property list with its target column" "/custom/ultimateimmo/property/immoproperty_list.php" -b "${crawljar}" -c "${crawljar}"
				targetchunk=$(sed -n '/name="search_target"/,/<\/select>/p' "${tmp}/property-list-target.html")
				targetlabel=$(printf '%s' "${targetchunk}" | sed -n 's/.*<option value="1">\([^<]*\)<\/option>.*/\1/p' | head -1)
				if [ -z "${targetlabel}" ]; then
					echo "ERROR: the target filter of the property list prints no labeled rent option"
					failed=1
				elif [ "${targetlabel}" = "Lieu" ] || [ "${targetlabel}" = "ImmoTargetRent" ]; then
					echo "ERROR: the target filter of the property list prints ${targetlabel} instead of the translated ImmoTargetRent label"
					failed=1
				elif [ "${targetlabel}" != "Location" ] && [ "${targetlabel}" != "Rent" ]; then
					echo "ERROR: the target filter of the property list prints ${targetlabel}, an unexpected label for the ImmoTargetRent option"
					failed=1
				fi
			fi
		fi
	fi
	# The Quittance button of the receipt card builds the PDF the
	# way a user reads it (the maintenance chat of the 2026-12-05:
	# the generation of a document never ran in the smoke, its
	# warnings stayed invisible): the walk opens the card, takes
	# the builddoc link with its token and follows it, the answer
	# judged like any page, then requires the generated file listed
	# by the documents area of the card.
	receiptcardfile="${tmp}/seeded-_custom_ultimateimmo_receipt_immoreceipt_card.php_id_${crawlreceipt}.html"
	builddochref=$(grep -oE 'action=builddoc&amp;id=[0-9]+&amp;token=[0-9a-f]+' "${receiptcardfile}" 2>/dev/null | head -1 || true)
	if [ -z "${builddochref}" ]; then
		echo "ERROR: the receipt card carries no builddoc link with its token, the Quittance button cannot generate"
		failed=1
	else
		# The replacement escapes its ampersand: a bare & in the
		# replacement of a bash pattern substitution expands to
		# nothing, the entities then traveling whole and the token
		# reading as an amp;token parameter the CSRF check of the
		# core sees as missing.
		builddocurl="/custom/ultimateimmo/receipt/immoreceipt_card.php?${builddochref//&amp;/\&}"
		if dict_request "${tmp}/builddoc-receipt.html" "the quittance build of the seeded receipt" "${builddocurl}" -b "${crawljar}" -c "${crawljar}"; then
			if ! grep -qF -- 'UITESTBUTTON-RECEIPT.pdf' "${tmp}/builddoc-receipt.html"; then
				echo "ERROR: the answer of the quittance build lists no UITESTBUTTON-RECEIPT.pdf, the generation wrote no file"
				failed=1
			fi
			# The generated file travels with the standard preview link
			# of the core: the pictopreview anchor of document.php, its
			# file parameter relative to the module root (the
			# maintenance chat of the 2026-12-06).
			if ! grep -qF -- 'pictopreview documentpreview' "${tmp}/builddoc-receipt.html"; then
				echo "ERROR: the documents area of the receipt card carries no standard preview link of its generated file"
				failed=1
			elif grep -qF -- 'attachment=0&amp;file=%2F' "${tmp}/builddoc-receipt.html"; then
				echo "ERROR: a preview link of the documents area starts its file parameter with an encoded slash"
				failed=1
			fi
		fi
	fi
fi

# The diagnostics page of the seeded property: the deposit dialog
# of a section activates its types through hidden active fields its
# toggle keeps in sync (the reported deposit answered the Type
# required error: the toggle only colored its row, no active field
# ever posted), the lessor dialog lists the Carrez superficies
# line, and one file deposited under two types (the DPE and the
# CREP of the lessor, the same document) must record both
# occurrences. The walk opens the page, then posts the deposit the
# way a browser does, with its file.
seededcard 'property diagnostics' "/custom/ultimateimmo/property/diagnostic.php?id=${crawlproperty}"
diagfile="${tmp}/seeded-_custom_ultimateimmo_property_diagnostic.php_id_${crawlproperty}.html"
if [ -f "${diagfile}" ]; then
	if ! grep -qF -- 'diagrow_lessor_CARREZ' "${diagfile}"; then
		echo "ERROR: the lessor dialog of the diagnostics page lists no Carrez line"
		failed=1
	fi
	if ! grep -qF -- 'name="active_lessor_DPE"' "${diagfile}"; then
		echo "ERROR: the dialog rows of the diagnostics page carry no hidden active field, a deposit never posts its type selection"
		failed=1
	fi
	# The token of the lessor deposit form: the last one printed
	# before its section hidden input.
	diagtoken=$(awk '/name="token" value="/{ if (match($0, /name="token" value="[^"]*"/)) { tok = substr($0, RSTART + 20, RLENGTH - 21) } } /name="section" value="lessor"/{ print tok; exit }' "${diagfile}")
	if [ -z "${diagtoken}" ]; then
		echo "ERROR: the lessor deposit form of the diagnostics page carries no token"
		failed=1
	else
		printf 'UITEST-DIAG document\n' > "${tmp}/uitest-diag.txt"
		if dict_request "${tmp}/diag-deposit.html" "the diagnostic deposit of the DPE and the CREP" "/custom/ultimateimmo/property/diagnostic.php?id=${crawlproperty}" -b "${crawljar}" -c "${crawljar}" -F "token=${diagtoken}" -F "action=adddoc" -F "id=${crawlproperty}" -F "section=lessor" -F "source=upload" -F "doc_label=UITEST-DIAG" -F "doc_ref=UITEST-DIAG" -F "dateest_lessor_day=1" -F "dateest_lessor_month=1" -F "dateest_lessor_year=2026" -F "active_lessor_DPE=1" -F "active_lessor_CREP=1" -F "docfile=@${tmp}/uitest-diag.txt"; then
			diagcount=$(grep -o -- '>UITEST-DIAG<' "${tmp}/diag-deposit.html" | wc -l)
			if [ "${diagcount}" -lt 2 ]; then
				echo "ERROR: the deposit answer lists ${diagcount} occurrence row of the deposited document, the DPE and the CREP rows must both carry it"
				failed=1
			fi
		fi
	fi
fi

# The REST routes of the module run against the same instance, the
# way an api client does (the router serves the api entry with the
# PATH_INFO of its routes): the status of the core api, the
# authorizations answer, one full CRUD round trip through the
# rental chain and the refusal matrix of the read-only key. Its
# failures are this step's failures, and the log scans below read
# the api requests too.
if ! bash "$(dirname "$0")/api-smoke.sh"; then
	failed=1
fi

# The server log is scanned at the end. The core itself warns under
# the built-in server and the forced authentication of this CI
# (QUERY_STRING and SERVER_ADMIN in main.inc.php, dol_loginmesg in
# core/login/functions_forceuser.php): those warnings belong to
# Dolibarr, not to this module, and would fail every run. Only the
# lines of the module and of the router are failures here; the
# per-page body check above still catches any warning a module page
# prints, whatever file raised it.
loglines=$(grep -iE '(PHP (Fatal error|Parse error|Warning|Deprecated|Notice))' "${log}" | grep -E '/custom/ultimateimmo/|smoke-router\.php' || true)
if [ -n "${loglines}" ]; then
	echo "ERROR: the server log holds a PHP error or warning of the module"
	printf '%s\n' "${loglines}" | head -30 | cut -c1-300
	failed=1
fi

# Dolibarr's own log is read as well: its ERR/WARN entries hold
# the database errors and module log entries the PHP server log
# does not. The DEBUG lines only inform; the per-page body check
# and the server log above already hold the PHP warnings. The ERR
# line of the expected refusal of the MCP smoke (the get of the
# deleted owner answers a 404 the tools report as a refused
# route) belongs to the smoke traffic, not to the module.
if [ -n "${DOLIBARR_DOCUMENTS_ROOT:-}" ] && [ -f "${dolibarr_log}" ]; then
	loglines=$(grep -aE ' (ERR|WARN) ' "${dolibarr_log}" | grep -aE 'ultimateimmo' | grep -av 'answered 404 for the tool' || true)
	if [ -n "${loglines}" ]; then
		echo "ERROR: dolibarr.log holds an ERR/WARN entry of the module"
		printf '%s\n' "${loglines}" | head -30 | cut -c1-300 | sed 's/^/ERROR: dolibarr.log: /'
		failed=1
	fi
fi

rm -rf "${tmp}"
exit "${failed}"
