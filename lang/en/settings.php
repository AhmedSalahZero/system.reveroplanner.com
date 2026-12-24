<?php

return [

    'plan_created'    => 'Installment plan ":name" created.',
    'plan_updated'    => 'Installment plan ":name" updated.',
    'plan_deleted'    => 'Installment plan ":name" deleted.',
    'plan_in_use'    => 'Installment plan ":name" was not deleted. It is used by: :studies. Choose another plan there first.',
    'plan_not_found'  => 'That installment plan could not be found.',
    'plan_empty'      => 'This plan has no payment events yet — add signing, reservation, or installment rows first.',

    'item_created'      => 'Expense item ":name" created.',
    'item_updated'      => 'Expense item ":name" updated.',
    'item_deleted'      => 'Expense item ":name" deleted.',

    'gov_expense_type_created' => 'Governmental expense type ":name" created.',
    'gov_expense_type_updated' => 'Governmental expense type ":name" updated.',
    'gov_expense_type_deleted' => 'Governmental expense type ":name" deleted.',

    'floor_type_created' => 'Floor type ":name" created.',
    'floor_type_updated' => 'Floor type ":name" updated.',
    'floor_type_deleted' => 'Floor type ":name" deleted.',


    'property_bank_created' => 'Property ":name" created.',
    'property_bank_saved'   => 'Property Bank template saved.',
    'property_bank_deleted' => 'Property ":name" deleted.',

    'property_type_created' => 'Type ":name" created.',
    'property_type_updated' => 'Type ":name" updated.',
    'property_type_deleted' => 'Type ":name" deleted.',

    'floor_capacity_exceeded' => 'This floor\'s units total :allocated m², which is more than the floor can hold (:capacity m² saleable). Reduce a unit\'s count or area, or increase the floor\'s construction %.',

    'floor_category_not_in_property' => 'A floor can only use the categories this property has. Add the category to the property first.',
    'unit_category_not_in_floor'     => 'A unit can only use a category that its floor has.',
    'unit_type_not_in_category'      => 'Choose a type that belongs to the unit\'s category.',
    'unit_category_not_in_property'  => 'The unit category must be one of this property\'s categories.',

    'construction_activity_created' => 'Construction activity ":name" created.',
    'construction_activity_updated' => 'Construction activity ":name" updated.',
    'construction_activity_deleted' => 'Construction activity ":name" deleted.',
    'service_type_created' => 'Service type ":name" created.',
    'service_type_updated' => 'Service type ":name" updated.',
    'service_type_deleted' => 'Service type ":name" deleted.',
    'price_factor_created' => 'Price factor ":name" created.',
    'price_factor_updated' => 'Price factor ":name" updated.',
    'price_factor_deleted' => 'Price factor ":name" deleted.',

    'plan_total_not_100' => 'The payments must add up to exactly 100% of the price. They add up to :total% now.',
];
