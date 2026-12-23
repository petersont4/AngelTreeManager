<x-scanner
    kind="id"
    label="Scan the guardian's ID"
    help="Uses the barcode on the back of a driver's license or state ID. No picture is kept."
    instructions="Hold the back of the card up to the camera, so the wide barcode fills most of the picture. It is read as soon as it is sharp enough."
    failed="No barcode could be read. Fill the photo with the wide barcode on the back, in good light, and hold steady. Or type the details in."
    done="Name, birthday and address filled in. Check them against the card, since people move."
    x-on:scanned="
        const id = $event.detail
        if (id.firstName) $wire.set('data.guardian_first_name', id.firstName, false)
        if (id.lastName) $wire.set('data.guardian_last_name', id.lastName, false)
        if (id.birthday) $wire.set('data.guardian_birthday', id.birthday, false)
        if (id.address) {
            // All together, so nothing is left over from an address typed earlier.
            $wire.set('data.address', id.address, false)
            $wire.set('data.address_2', id.address2, false)
            $wire.set('data.city', id.city, false)
            $wire.set('data.state', id.state, false)
            $wire.set('data.zip', id.zip) // Without false, so the address is checked for duplicates.
        }
    "
/>
