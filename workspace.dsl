workspace {

    !identifiers hierarchical

    model {
        properties {
            "structurizr.groupSeparator" "/"
        }

        softwareSystem = softwareSystem "VilnaCRM" {
            webApplication = container "PHP Service Template" {

                group "Application" {
                    healthCheckController = component "HealthCheckController" "Handles health check requests" "Controller" {
                        tags "Item"
                    }
                }

                group "Domain" {
                    uuidValueObject = component "Uuid" "Represents a UUID" "ValueObject" {
                        tags "Item"
                    }
                    healthCheckEvent = component "HealthCheckEvent" "Represents a health check event" "DomainEvent" {
                        tags "Item"
                    }
                    uuidFactoryInterface = component "UuidFactoryInterface" "Interface for UUID creation" "Factory" {
                        tags "Item"
                    }
                    eventIdFactoryInterface = component "EventIdFactoryInterface" "Interface for the ids of events" "Factory" {
                        tags "Item"
                    }
                }

                group "Infrastructure" {
                    dbCheckSubscriber = component "DBCheckSubscriber" "Checks database health" "EventSubscriber" {
                        tags "Item"
                    }
                    cacheCheckSubscriber = component "CacheCheckSubscriber" "Checks cache health" "EventSubscriber" {
                        tags "Item"
                    }
                    brokerCheckSubscriber = component "BrokerCheckSubscriber" "Checks message broker health" "EventSubscriber" {
                        tags "Item"
                    }
                    uuidFactory = component "UuidFactory" "Creates UUIDs" "Factory" {
                        tags "Item"
                    }
                    inMemorySymfonyEventBus = component "InMemorySymfonyEventBus" "Handles event publishing" "EventBus" {
                        tags "Item"
                    }
                    outboxEventBus = component "OutboxEventBus" "Stores the events that other services read" "EventBus" {
                        tags "Item"
                    }
                    uuidV7EventIdFactory = component "UuidV7EventIdFactory" "Creates the ids of events" "Factory" {
                        tags "Item"
                    }
                    outboxRelay = component "OutboxRelay" "Publishes the stored events" "Worker of messenger-kafka" {
                        tags "Item"
                    }
                    kafkaTransport = component "KafkaTransport" "Reads events, retries them and stores dead letters" "Worker of messenger-kafka" {
                        tags "Item"
                    }
                    uuidTransformer = component "UuidTransformer" "Transforms UUIDs" "Transformer" {
                        tags "Item"
                    }
                }

                database = component "Database" "Stores application data" "PostgreSQL" {
                    tags "Database"
                }
                cache = component "Cache" "Caches application data" "Valkey" {
                    tags "Database"
                }
                messageBroker = component "Message Broker" "Handles asynchronous messaging" "Kafka" {
                    tags "Database"
                }

                healthCheckController -> healthCheckEvent "creates"
                healthCheckEvent -> dbCheckSubscriber "triggers"
                healthCheckEvent -> cacheCheckSubscriber "triggers"
                healthCheckEvent -> brokerCheckSubscriber "triggers"
                uuidTransformer -> uuidFactoryInterface "uses"
                uuidFactory -> uuidFactoryInterface "implements"
                uuidFactory -> uuidValueObject "creates"
                dbCheckSubscriber -> database "checks"
                cacheCheckSubscriber -> cache "checks"
                brokerCheckSubscriber -> messageBroker "checks"
                inMemorySymfonyEventBus -> uuidFactory "uses"
                outboxEventBus -> inMemorySymfonyEventBus "tells the subscribers"
                outboxEventBus -> database "stores events in the outbox"
                outboxRelay -> database "claims events"
                outboxRelay -> messageBroker "publishes events"
                uuidV7EventIdFactory -> eventIdFactoryInterface "implements"
                kafkaTransport -> messageBroker "consumes events, writes retries and dead letters"
                kafkaTransport -> database "marks processed events, stores dead letters of foreign topics"
            }
        }
    }

    views {
        component softwareSystem.webApplication "Components_All" {
            include *
        }

        styles {
            element "Item" {
                color white
                background #34abeb
            }
            element "Database" {
                color white
                shape cylinder
                background #34abeb
            }
        }
    }
}