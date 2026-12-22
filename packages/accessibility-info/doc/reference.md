# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `AccessibilityInfo` | The valid information of a venue or an event; its changes, gaps, step-free entrances, current disruptions and answers. |
| `Subject` | A venue or an event. |
| `Level` | The wheelchair summary, with OpenStreetMap's values: yes, limited, no. |
| `Entrance` | A way in and out, with its steps, step height, door width, ramp and automatic door. |
| `Toilet` | A toilet room, where it is and what it has. |
| `Offer` | A support offered, always there or on request, with the days of notice to ask. |
| `Feature` | The supports and facilities, as stable keys, with their English label. |
| `Availability` | Provided, or on request. |
| `Photo` | A photograph of the place and its description. |
| `Sensory` | The noise, the flashing lights and a description. |
| `Noise` | Quiet, moderate, loud or varies. |
| `FireAlarm` | Audible, visual, tactile or a voice message. |
| `Contact` | Who answers questions and accommodation requests: an email address, a phone number or both. |
| `Consultation` | Who reviewed the information, and when. |
| `ServiceDogs` | Admitted everywhere, or restricted where the law or safety requires, with the alternative. |
| `Disruption` | A notice that a feature is out of service, with its estimated end, alternatives and contact. |
| `Gap` | A piece CAN-ASC-5.2.1 asks to publish that is missing, with its clause (`clause()`) and subclause (`reference()`). |
| `View\Answer` | What the information says about one need a visitor named. |
| `View\SchemaOrg` | The schema.org `amenityFeature` values of the information. |
| `Format\AccessibilityInfoJson` | The stored form of the information, as JSON or as an array. |
| `Exception\AccessibilityInfoException` | Every exception the library throws. |
| `Exception\InvalidAccessibilityInfo` | Information, a part of it or a stored form that breaks a rule, with the place and the reason. |
| `Exception\UnknownEntry` | A removal that names an entry the information lacks. |
